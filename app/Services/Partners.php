<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FundingPartner;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\LoanTransfer;
use App\Models\PartnerClaim;
use App\Models\PartnerPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Loans given together with another lender. The borrower sees one loan; behind it each lender owns a part,
 * carries the loss on that part, and gets its part of every payment. Of fees and late charges it gets
 * only what was agreed, for we do the work. A loan can also be sold to a partner later (see LoanTransfers).
 *
 * What is owed to a partner is never typed in: it is the money it sent, less what was lent for it, plus its part of what came back.
 */
class Partners
{
    private const PAID_OUT = ['Disbursed', 'Active', 'Paid', 'Written_Off'];

    public function __construct(private readonly JournalPoster $journals) {}

    /** Above zero we owe the partner; below zero we lent its part before it sent the money. */
    public function balance(FundingPartner $partner, ?CarbonImmutable $upTo = null): float
    {
        return round((float) $this->movements($partner, $upTo)->sum('amount'), 2);
    }

    /** Principal of the partner that is still with borrowers. */
    public function outstanding(FundingPartner $partner): float
    {
        return round($partner->loans()->whereIn('status', ['Disbursed', 'Active'])->get()->sum(fn (Loan $loan) => $loan->partnerPrincipal((float) $loan->outstanding_principal)), 2);
    }

    /**
     * Everything that changed what we owe the partner, oldest first.
     *
     * @return Collection<int, array{date: string, what: string, loan: Loan|null, principal: float, interest: float, fees: float, amount: float}>
     */
    public function movements(FundingPartner $partner, ?CarbonImmutable $upTo = null): Collection
    {
        $row = fn (string $date, string $what, ?Loan $loan, float $principal, float $interest, float $fees = 0): array => ['date' => $date, 'what' => $what, 'loan' => $loan, 'principal' => $principal, 'interest' => $interest, 'fees' => $fees, 'amount' => round($principal + $interest + $fees, 2)];
        // A loan was either lent together from the first day, or bought on a later one.
        $bought = $partner->transfers()->withoutGlobalScopes()->whereNotNull('sale_adjustment_id')->with(['saleAdjustment', 'returnAdjustment'])->get();
        $everBought = LoanTransfer::withoutGlobalScopes()->whereNotNull('sale_adjustment_id')->select('loan_id');
        $lent = $partner->loans()->withoutGlobalScopes()->whereIn('status', self::PAID_OUT)->whereNotNull('disbursement_date')->whereNotIn('id', $everBought)->get()->keyBy('id');
        $loans = $lent->union(Loan::withoutGlobalScopes()->whereKey($bought->pluck('loan_id'))->get()->keyBy('id'));

        // What happened to a bought loan before the sale or after it went back is not the partner's.
        $isTheirs = fn (LoanRepayment|LoanAdjustment $event): bool => $lent->has($event->loan_id)
            || $bought->contains(fn (LoanTransfer $transfer) => $transfer->loan_id === $event->loan_id && $event->sequence > $transfer->saleAdjustment->sequence && (! $transfer->returnAdjustment || $event->sequence < $transfer->returnAdjustment->sequence));
        $shareOf = fn (LoanAdjustment $change): float => (float) ($lent[$change->loan_id]->partner_share ?? $bought->last(fn (LoanTransfer $transfer) => $transfer->loan_id === $change->loan_id && $change->sequence > $transfer->saleAdjustment->sequence)->share_percent);

        $changes = LoanAdjustment::withoutGlobalScopes()->standing()->whereIn('loan_id', $loans->keys())->where('principal_change', '!=', 0)->get()->filter($isTheirs);
        $laterParts = $changes->where('kind', LoanAdjustment::PAYOUT)->groupBy('loan_id')->map->sum('principal_change');

        return $lent->map(fn (Loan $loan) => $row($loan->disbursement_date->toDateString(), 'Lent', $loan, -$loan->partnerPrincipal((float) $loan->disbursed_amount - ($laterParts[$loan->id] ?? 0)), 0, $loan->partnerFees((float) $loan->processing_fee)))->values()->toBase()
            ->concat($bought->map(fn (LoanTransfer $transfer) => $row($transfer->sells_on->toDateString(), 'Bought '.$transfer->share_percent.'% of a loan', $loans[$transfer->loan_id], -$transfer->price, 0)))
            ->concat($bought->whereNotNull('return_adjustment_id')->map(fn (LoanTransfer $transfer) => $row($transfer->returns_on->toDateString(), 'Sold back to us', $loans[$transfer->loan_id], $transfer->return_price, 0)))
            ->concat($changes->map(fn (LoanAdjustment $change) => $row($change->happened_on->toDateString(), LoanAdjustment::NAMES[$change->kind], $loans[$change->loan_id], -round((float) $change->principal_change * $shareOf($change) / 100, 2), 0)))
            ->concat(LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->whereIn('loan_id', $loans->keys())->get(['id', 'loan_id', 'sequence', 'payment_date', 'payment_no', 'partner_principal', 'partner_interest', 'partner_fees'])->filter($isTheirs)
                ->map(fn (LoanRepayment $payment) => $row($payment->payment_date->toDateString(), 'Repaid '.$payment->payment_no, $loans[$payment->loan_id], (float) $payment->partner_principal, (float) $payment->partner_interest, (float) $payment->partner_fees)))
            // A written-off loan cannot be bought back, so only the owner of today can recover money on it.
            ->concat(LoanRecovery::withoutGlobalScopes()->standing()->whereIn('loan_id', $loans->where('funding_partner_id', $partner->id)->keys())->get()
                ->map(fn (LoanRecovery $recovery) => $row($recovery->paid_on->toDateString(), 'Recovered '.$recovery->receipt_no, $loans[$recovery->loan_id], (float) $recovery->partner_amount, 0)))
            ->concat($partner->payments()->whereNull('reversed_at')->get()
                ->map(fn (PartnerPayment $payment) => $row($payment->paid_on->toDateString(), ($payment->direction === 'in' ? 'Received from the partner' : 'Paid to the partner').($payment->reference ? ' '.$payment->reference : ''), null, ($payment->direction === 'in' ? 1 : -1) * (float) $payment->amount, 0)))
            ->concat($partner->claims()->withoutGlobalScopes()->with(['loan' => fn ($query) => $query->withoutGlobalScopes()])->get()->flatMap(fn (PartnerClaim $claim) => array_filter([
                $row($claim->claimed_on->toDateString(), 'Loss cover claimed', $claim->loan, -$claim->amount, 0),
                $claim->status === PartnerClaim::RETURNED ? $row($claim->ended_on->toDateString(), 'Loss cover given back', $claim->loan, $claim->amount, 0) : null,
            ])))
            ->when($upTo, fn (Collection $rows) => $rows->where('date', '<=', $upTo->toDateString()))
            ->sortBy('date')->values();
    }

    /** @param  array{direction: string, amount: float|string, paid_on: string, payment_method: string, reference?: string|null}  $data */
    public function pay(FundingPartner $partner, array $data, int $userId): PartnerPayment
    {
        return DB::transaction(function () use ($partner, $data, $userId): PartnerPayment {
            $partner = FundingPartner::whereKey($partner->id)->lockForUpdate()->firstOrFail();
            if ($data['direction'] === 'out' && (float) $data['amount'] > $owed = max(0, $this->balance($partner))) {
                throw new \DomainException('Only TZS '.number_format($owed, 2).' is owed to '.$partner->name.'.');
            }
            $payment = $partner->payments()->create($data + ['institution_id' => $partner->institution_id, 'created_by' => $userId]);
            $this->journals->post($this->journals->partnerPayment($payment->setRelation('partner', $partner)));
            AuditLog::record('PAY', $partner, $partner->name, ($data['direction'] === 'in' ? 'Received from ' : 'Paid to ').$partner->name.' TZS '.number_format((float) $data['amount']));

            return $payment;
        });
    }

    public function reverse(PartnerPayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId): void {
            $payment = PartnerPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->reversed_at) {
                throw new \DomainException('This has already been reversed.');
            }
            $payment->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            if ($journal = $this->journals->existing('partner_payment', $payment->id)) {
                $this->journals->post($this->journals->reversal($journal, 'partner_payment_reversal', $payment->id, $reason, $userId));
            }
            AuditLog::record('REVERSE', $payment->partner, $payment->partner->name, 'Reversed TZS '.number_format((float) $payment->amount).': '.$reason);
        });
    }
}
