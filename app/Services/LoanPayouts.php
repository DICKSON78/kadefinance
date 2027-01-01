<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientRefund;
use App\Models\FundingPartner;
use App\Models\GatewayPayout;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanPause;
use App\Models\LoanPayout;
use App\Models\LoanRepayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Pays out an approved loan, at once or in parts, and takes a payout back when it never reached the borrower. */
class LoanPayouts
{
    public function __construct(private readonly JournalPoster $journals, private readonly RepaymentService $repayments, private readonly LoanSchedules $schedules, private readonly MoneySendings $sendings, private readonly GoodsLoans $goods, private readonly Currencies $currencies) {}

    /**
     * Writes down in which parts the loan will be paid out.
     *
     * @param  list<array{planned_on: string, amount: float|string, condition?: string|null}>  $parts
     */
    public function plan(Loan $loan, array $parts): void
    {
        $total = (float) $loan->approved_amount;
        if (count($parts) > 1 && abs(collect($parts)->sum('amount') - $total) >= 1) {
            throw new \DomainException('The parts must add up to the TZS '.number_format($total).' of the loan.');
        }
        if ($loan->refinances_loan_id && count($parts) > 1) {
            throw new \DomainException('A loan that clears another one is paid out at once.');
        }
        DB::transaction(function () use ($loan, $parts): void {
            $loan->payouts()->delete();
            foreach (count($parts) > 1 ? $parts : [] as $part) {
                $loan->payouts()->create([...$part, 'institution_id' => $loan->institution_id, 'fx_rate' => $loan->isForeign() ? $loan->fx_rate : null]);
            }
            AuditLog::record('UPDATE', $loan, $loan->loan_no, count($parts) > 1 ? 'Paid out in '.count($parts).' parts' : 'Paid out at once');
        });
    }

    /** What a payout on this day would bring to the borrower or the seller. */
    public function net(Loan $loan, Carbon $date): float
    {
        return round((float) ($loan->payouts->first()?->amount ?? $loan->approved_amount) - $loan->deductions() - $this->stillOwed($loan->refinances, $date), 2);
    }

    private function stillOwed(?Loan $old, Carbon $date): float
    {
        return $old && in_array($old->status, ['Disbursed', 'Active'], true) ? $this->repayments->payoffAmount($old, $date) : 0.0;
    }

    /**
     * @param  array{payout_provider?: ?string, payout_account?: ?string, payout_name?: ?string, payout_reference?: ?string, payout_note?: ?string}  $place  Where the money is sent; what is left out is taken from the application.
     * @return float What reached the borrower's hand.
     */
    public function payOut(Loan $loan, Carbon $date, string $method, int $userId, ?FundingPartner $partner = null, ?float $partnerShare = null, ?Carbon $firstDue = null, array $place = []): float
    {
        return DB::transaction(function () use ($loan, $date, $method, $userId, $partner, $partnerShare, $firstDue, $place): float {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($loan->status !== 'Approved') {
                throw new \DomainException('This loan was already paid out, or is not approved.');
            }
            if ($loan->application_date?->gt($date)) {
                throw new \DomainException('The loan was applied for on '.$loan->application_date->format('d M Y').'. It cannot be paid out before that day.');
            }
            Stamp::ensureUploaded((int) $loan->institution_id);
            // The borrower gets the amount in the currency of the loan, at the rate of the day.
            $this->currencies->bringApplication($loan, Currencies::rate((int) $loan->institution_id, $loan->currency ?? Currencies::HOME, $date));
            $this->ensureSeller($loan, $method);
            app(Signings::class)->ensureMayPay($loan, $userId);
            app(LoanOffers::class)->ensureAgreed($loan);
            app(LoanCover::class)->ensureChosen($loan);
            if ($firstDue?->lte($date)) {
                throw new \DomainException('The first installment must be due after the loan is paid out.');
            }
            $parts = $loan->payouts;
            if ($parts->isNotEmpty() && abs($parts->sum('amount') - (float) $loan->approved_amount) >= 1) {
                throw new \DomainException('The parts of this loan no longer add up to the TZS '.number_format((float) $loan->approved_amount).' approved. Correct them first.');
            }
            $amount = (float) ($parts->first()?->amount ?? $loan->approved_amount);

            $old = $loan->refinances;
            $payoff = $this->stillOwed($old, $date);
            $net = $amount - $loan->deductions() - $payoff;
            if ($net < 0) {
                throw new \DomainException($payoff > 0 ? 'After fees, the new loan does not cover the TZS '.number_format($payoff).' owed on '.$old->loan_no.'.' : 'The first part does not cover the fees of the loan.');
            }

            $insurer = $loan->insurance_fee > 0 ? $loan->product?->insurer : null;
            $loan->update([
                'status' => 'Disbursed',
                'refinanced_amount' => $payoff,
                'disbursed_amount' => $amount,
                'disbursement_date' => $date->toDateString(),
                'first_due_on' => $firstDue?->toDateString(),
                'disbursed_by' => $userId,
                // The terms of the day: a later change of the partner's terms leaves this loan as it is.
                'funding_partner_id' => $partner?->id,
                'partner_share' => $partner ? ($partnerShare ?? $partner->share_percent) : 0,
                'partner_interest_share' => $partner?->interest_percent ?? 0,
                'partner_fee_share' => $partner?->fee_percent ?? 0,
                'insurer_id' => $insurer?->id,
                'insurance_premium' => $insurer ? round($loan->insurance_fee * (100 - $insurer->commission_pct) / 100) : 0,
            ]);
            $loan->charges()->update(['status' => 'Collected', 'collected_at' => $date]);

            // Replace the undated application schedule with the dated one.
            $loan->schedules()->delete();
            $this->schedules->build($loan, $amount, $date);
            $parts->first()?->update(['paid_on' => $date->toDateString()]);

            // A loan whose payout was taken back is booked again.
            $this->journals->post($this->journals->disbursement($loan, $method), again: $this->journals->isUndone('loan_disbursement', $loan->id));
            $this->send($loan, $date, $net, $method, $place, $userId);
            app(Originators::class)->earn($loan);
            if ($payoff > 0) {
                $this->repayments->record($old, $payoff, $date, JournalPoster::TOP_UP, 'Cleared by '.$loan->loan_no, $userId);
            }
            $this->currencies->catchUp($loan, $userId);
            AuditLog::record('DISBURSE', $loan, $loan->loan_no, 'Loan disbursed, net TZS '.number_format($net, 2).($parts->isNotEmpty() ? ', part 1 of '.$parts->count() : '').($partner ? ', '.(float) $loan->partner_share.'% with '.$partner->name : ''));
            app(Webhooks::class)->loan('loan.disbursed', $loan);

            return $net;
        });
    }

    /**
     * Pays the next part of a loan. The installments still to come grow with it.
     *
     * @param  array<string, ?string>  $place
     */
    public function payPart(LoanPayout $part, Carbon $date, string $method, int $userId, array $place = []): LoanAdjustment
    {
        return DB::transaction(function () use ($part, $date, $method, $userId, $place): LoanAdjustment {
            $part = LoanPayout::whereKey($part->id)->lockForUpdate()->firstOrFail();
            $loan = $part->loan;
            if ($part->paid_on) {
                throw new \DomainException('This part was already paid out.');
            }
            $this->ensureSeller($loan, $method);
            if ($loan->frozen_on) {
                throw new \DomainException('This loan is frozen.');
            }
            app(Signings::class)->ensureNotSigner($loan, $userId);
            if ($loan->daysOverdue() > 0) {
                throw new \DomainException('The loan is late. The next part is paid when nothing is late.');
            }
            if ($loan->payouts()->whereNull('paid_on')->first()?->isNot($part)) {
                throw new \DomainException('An earlier part has not been paid out yet.');
            }
            $change = $this->repayments->adjust($loan, new LoanAdjustment(['kind' => LoanAdjustment::PAYOUT, 'happened_on' => $date->toDateString(), 'amount' => $part->amount, 'payment_method' => $method, 'reason' => $part->condition ?: 'Next part of the loan']), $userId);
            $part->update(['paid_on' => $date->toDateString(), 'loan_adjustment_id' => $change->id]);
            $this->send($loan, $date, (float) $part->amount, $method, $place, $userId, $change);

            return $change;
        });
    }

    /** @param  array<string, ?string>  $place */
    private function send(Loan $loan, Carbon $date, float $amount, string $method, array $place, int $userId, ?LoanAdjustment $part = null): void
    {
        $method === GoodsLoans::LATER ? $this->goods->owe($loan, $date, $amount, $userId, $part) : $this->sendings->record($loan, $date, $amount, $place['method'] ?? $method, $place, $userId, $part);
    }

    /** Money that the gateway is sending or has delivered cannot be made undone in the books. */
    private function ensureNotSent(Loan $loan, ?LoanAdjustment $part = null): void
    {
        $sent = GatewayPayout::where('loan_id', $loan->id)->where('loan_adjustment_id', $part?->id)->where('status', '!=', GatewayPayout::FAILED)->first();
        if ($sent) {
            throw new \DomainException($sent->status === GatewayPayout::ARRIVED ? 'ClickPesa says this money arrived, so the payout stays.' : 'ClickPesa is still sending this money. Wait for its answer.');
        }
    }

    private function ensureSeller(Loan $loan, string $method): void
    {
        $problem = match (true) {
            ! $loan->givesGoods() => $method === GoodsLoans::LATER ? 'Only the seller of goods can be paid later.' : null,
            ! $loan->vendor?->is_active => 'The seller of these goods is no longer active. Choose another one on the application.',
            (float) $loan->approved_amount > $this->goods->worth($loan->goods) => 'The goods cost less than the loan. Correct the application first.',
            default => null,
        };
        if ($problem) {
            throw new \DomainException($problem);
        }
    }

    public function cancelChange(LoanAdjustment $change, string $reason, int $userId): void
    {
        DB::transaction(function () use ($change, $reason, $userId): void {
            if (in_array($change->kind, LoanAdjustment::BY_ITSELF, true)) {
                throw new \DomainException('This follows from something else and cannot be taken back alone.');
            }
            $this->ensureNotSent($change->loan, $change);
            $this->repayments->cancelAdjustment($change, $reason, $userId);
            LoanPayout::where('loan_adjustment_id', $change->id)->update(['paid_on' => null, 'loan_adjustment_id' => null]);
            $this->sendings->takeBack($change->loan, $change);
            $this->goods->takeBack($change->loan, $reason, $change);
        });
    }

    /** The money never reached the borrower: the loan is approved again, as if it was not paid out. */
    public function undo(Loan $loan, string $reason, int $userId): void
    {
        DB::transaction(function () use ($loan, $reason, $userId): void {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            $started = LoanRepayment::where('loan_id', $loan->id)->exists() || LoanPause::where('loan_id', $loan->id)->standing()->exists() || LoanAdjustment::where('loan_id', $loan->id)->where('kind', '!=', LoanAdjustment::RESTATE)->standing()->exists()
                || ClientRefund::where('loan_id', $loan->id)->whereNull('reversed_at')->exists();
            $this->ensureNotSent($loan);
            $problem = match (true) {
                ! in_array($loan->status, ['Disbursed', 'Active'], true) => 'Only a running loan can have its payout taken back.',
                $started || $loan->is_restructured => 'Payments or changes were already recorded on this loan. Reverse them first.',
                $loan->schedules()->where('fees', '>', 0)->exists() => 'A charge was already added to this loan.',
                ! $this->journals->existing('loan_disbursement', $loan->id) => 'This loan was brought over from another system, so it has no payout to take back.',
                default => null,
            };
            if ($problem) {
                throw new \DomainException($problem);
            }

            foreach (LoanAdjustment::where('loan_id', $loan->id)->where('kind', LoanAdjustment::RESTATE)->standing()->orderByDesc('sequence')->get() as $restated) {
                $this->repayments->cancelAdjustment($restated, $reason, $userId);
            }
            $loan->refresh();
            $this->journals->undo('loan_disbursement', $loan->id, $reason, $userId);
            $this->sendings->takeBack($loan);
            $this->goods->takeBack($loan, $reason);
            app(Originators::class)->takeBack($loan, $reason, $userId);
            if ((float) $loan->refinanced_amount > 0 && $loan->refinances) {
                $cleared = LoanRepayment::where('loan_id', $loan->refinances_loan_id)->where('payment_method', JournalPoster::TOP_UP)->latest('id')->first();
                if ($cleared) {
                    $this->repayments->reverse($cleared, $reason, $userId, withTopUp: true);
                }
            }
            $loan->update(['status' => 'Approved', 'disbursed_amount' => null, 'disbursement_date' => null, 'disbursed_by' => null, 'maturity_date' => null, 'first_due_on' => null, 'refinanced_amount' => 0,
                'funding_partner_id' => null, 'partner_share' => 0, 'partner_interest_share' => 0, 'partner_fee_share' => 0, 'insurance_premium' => 0, 'frozen_on' => null, 'freeze_reason' => null]);
            $loan->charges()->update(['status' => 'Pending', 'collected_at' => null]);
            $loan->payouts()->update(['paid_on' => null]);
            $this->schedules->build($loan, (float) $loan->approved_amount);
            $this->currencies->bringApplication($loan->refresh(), Currencies::rate((int) $loan->institution_id, $loan->currency ?? Currencies::HOME));
            AuditLog::record('UNDO_DISBURSE', $loan, $loan->loan_no, 'Payout taken back: '.$reason);
            app(Webhooks::class)->loan('loan.disbursement_reversed', $loan);
        });
    }
}
