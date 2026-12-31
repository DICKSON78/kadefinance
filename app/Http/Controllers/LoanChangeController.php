<?php

namespace App\Http\Controllers;

use App\Models\GatewayPayout;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanPayout;
use App\Models\LoanRepayment;
use App\Services\GatewayPayouts;
use App\Services\GoodsLoans;
use App\Services\JournalPoster;
use App\Services\LoanCare;
use App\Services\LoanPayouts;
use App\Services\MoneySendings;
use App\Services\RepaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Changes to a loan that are neither a payment nor a new schedule. Each can be taken back. */
class LoanChangeController extends Controller
{
    public function __construct(private readonly RepaymentService $repayments, private readonly LoanPayouts $payouts, private readonly LoanCare $care) {}

    public function waive(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate(['part' => ['required', 'in:interest,fees,penalty,goodwill'], 'amount' => ['required', 'numeric', 'min:1'], 'reason' => ['required', 'string', 'max:255']]);

        // Goodwill also covers principal, so it is a payment that the institution makes itself.
        return $this->attempt(fn () => $data['part'] === 'goodwill'
            ? $this->repayments->record($loan, (float) $data['amount'], today(), JournalPoster::GOODWILL, $data['reason'], $request->user()->id)
            : $this->change($loan, LoanAdjustment::WAIVER, $data, $request->user()->id), 'The borrower no longer has to pay TZS '.number_format((float) $data['amount']).'.');
    }

    /** Late amounts go over the coming installments, or to new ones at the end. */
    public function respread(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:'.LoanAdjustment::SPREAD.','.LoanAdjustment::EXTEND], 'installments' => ['nullable', 'required_if:kind,'.LoanAdjustment::EXTEND, 'integer', 'min:1', 'max:60'],
            'distress' => ['nullable', 'boolean'], 'reason' => ['required', 'string', 'max:255'],
        ]);
        $data['distress'] = $request->boolean('distress');

        return $this->attempt(fn () => $this->change($loan, $data['kind'], $data, $request->user()->id), 'The late amounts have new dates.');
    }

    public function correct(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1'], 'reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->change($loan, LoanAdjustment::CORRECTION, $data, $request->user()->id), 'TZS '.number_format((float) $data['amount']).' was added to the principal.');
    }

    /** The bank or mobile operator took a payment back, whole or in part. */
    public function chargeback(Request $request, LoanRepayment $repayment): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1'], 'reason' => ['required', 'string', 'max:255']]);
        $taken = (float) LoanAdjustment::where('loan_repayment_id', $repayment->id)->standing()->sum('amount');

        return $this->attempt(function () use ($repayment, $data, $taken, $request): void {
            if (! in_array($repayment->payment_method, ['Bank', 'Mobile_Money', 'Clickpesa'], true)) {
                throw new \DomainException('Only a payment through a bank or a phone can be taken back. Reverse it instead.');
            }
            if ((float) $data['amount'] > $left = (float) $repayment->amount - $taken) {
                throw new \DomainException('At most TZS '.number_format($left).' of this payment can be taken back.');
            }
            $this->change($repayment->loan, LoanAdjustment::CHARGEBACK, $data + ['loan_repayment_id' => $repayment->id, 'payment_method' => $repayment->payment_method], $request->user()->id);
        }, 'TZS '.number_format((float) $data['amount']).' is owed again.');
    }

    public function cancel(Request $request, LoanAdjustment $adjustment): RedirectResponse
    {
        return $this->attempt(fn () => $this->payouts->cancelChange($adjustment, $this->reason($request), $request->user()->id), 'The change was taken back.');
    }

    public function freeze(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate(['frozen_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:'.($loan->disbursement_date?->toDateString() ?? '1900-01-01')], 'reason' => ['required', 'string', 'max:255']]);

        return $this->attempt(fn () => $this->care->freeze($loan, Carbon::parse($data['frozen_on']), $data['reason']), 'The loan is frozen. No interest and no late charges are added.');
    }

    public function unfreeze(Request $request, Loan $loan): RedirectResponse
    {
        return $this->attempt(fn () => $this->care->unfreeze($loan, $request->user()->id), 'The loan runs again.');
    }

    public function undoPayout(Request $request, Loan $loan): RedirectResponse
    {
        return $this->attempt(fn () => $this->payouts->undo($loan, $this->reason($request), $request->user()->id), 'The payout was taken back. The loan is approved again.');
    }

    public function undoWriteOff(Request $request, Loan $loan): RedirectResponse
    {
        return $this->attempt(fn () => $this->care->undoWriteOff($loan, $this->reason($request), $request->user()->id), 'The write-off was taken back.');
    }

    public function useDeposit(Request $request, Loan $loan): RedirectResponse
    {
        $amount = (float) $request->validate(['amount' => ['required', 'numeric', 'min:1']])['amount'];

        return $this->attempt(fn () => $this->care->useDeposit($loan, $amount, $request->user()->id), 'TZS '.number_format($amount).' of the deposit paid the loan.');
    }

    public function plan(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved'], true), 403);
        $parts = $request->validate([
            'parts' => ['nullable', 'array', 'max:24'], 'parts.*.planned_on' => ['required', 'date_format:Y-m-d'], 'parts.*.amount' => ['required', 'numeric', 'min:1000'], 'parts.*.condition' => ['nullable', 'string', 'max:255'],
        ])['parts'] ?? [];

        return $this->attempt(fn () => $this->payouts->plan($loan, collect($parts)->sortBy('planned_on')->values()->all()), 'Saved.');
    }

    public function payPart(Request $request, LoanPayout $payout): RedirectResponse
    {
        $method = $request->validate(['payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'.($payout->loan->givesGoods() ? ','.GoodsLoans::LATER : '')]])['payment_method'];
        $place = app(MoneySendings::class)->placeFrom($request, $payout->loan, $method);

        if ($request->boolean('through_gateway')) {
            return $this->attempt(function () use ($payout, $method, $place, $request): void {
                $sent = app(GatewayPayouts::class)->send($payout->loan, (float) $payout->amount, $method, $place, $request->user()->id, fn (array $place) => $this->payouts->payPart($payout, today(), 'Clickpesa', $request->user()->id, $place));
                if ($sent->status === GatewayPayout::FAILED) {
                    throw new \DomainException('The money was not sent. '.$sent->message);
                }
            }, 'TZS '.number_format((float) $payout->amount).' is on its way.');
        }

        return $this->attempt(fn () => $this->payouts->payPart($payout, today(), $method, $request->user()->id, $place), 'TZS '.number_format((float) $payout->amount).' was paid out.');
    }

    /** @param  array<string, mixed>  $data */
    private function change(Loan $loan, string $kind, array $data, int $userId): void
    {
        $this->repayments->adjust($loan, new LoanAdjustment(['kind' => $kind, 'happened_on' => today()->toDateString(), ...$data]), $userId);
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', $done);
    }
}
