<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanRestructure;
use App\Models\RepaymentSchedule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Restructuring: what is left of a loan is owed on new terms. Interest, fees and late charges that were
 * not paid go along in equal parts, unless a director forgives them, and then it is written down.
 *
 * @phpstan-type Terms array{type: string, reason: string, new_tenor: int|string, new_interest_rate: float|string, holiday_installments?: int|string|null, arrears_forgiven?: float|string|null, interest_forgiven?: float|string|null, charges_forgiven?: float|string|null, fee?: float|string|null}
 */
class NewTerms
{
    public function __construct(
        private readonly RepaymentService $repayments,
        private readonly LoanSchedules $schedules,
        private readonly JournalPoster $journals,
    ) {}

    /** Why the loan cannot have new terms now, if it cannot. */
    public function whyNot(Loan $loan): ?string
    {
        return match (true) {
            ! in_array($loan->status, ['Disbursed', 'Active'], true) => 'Only active loans can be restructured.',
            $loan->frozen_on !== null => 'This loan is frozen. Let it run again first.',
            (float) $loan->outstandingPrincipal <= 0 => 'No principal is left on this loan.',
            default => null,
        };
    }

    /** The highest rate the new terms may have: that of the loan or of its product, whichever is more. */
    public function highestRate(Loan $loan): float
    {
        $product = $loan->product;

        return max((float) $loan->interest_rate, $product && $product->rate_frequency === $loan->rate_frequency ? (float) $product->interest_rate : 0);
    }

    /**
     * @param  Terms  $terms
     *
     * @throws \DomainException
     */
    public function give(Loan $loan, array $terms, User $director): LoanRestructure
    {
        return DB::transaction(function () use ($loan, $terms, $director): LoanRestructure {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($problem = $this->whyNot($loan)) {
                throw new \DomainException($problem);
            }

            $forgiven = ['principal' => (float) ($terms['arrears_forgiven'] ?? 0), 'interest' => (float) ($terms['interest_forgiven'] ?? 0), 'charges' => (float) ($terms['charges_forgiven'] ?? 0)];
            $owed = $this->repayments->owedBesidesPrincipal($loan, today());
            $charges = round($owed['fees'] + $owed['penalty'], 2);
            $principal = round($loan->outstandingPrincipal - $forgiven['principal'], 2);
            if ($principal <= 0) {
                throw new \DomainException('Forgiving the whole principal is a write-off, not new terms.');
            }
            if ($forgiven['interest'] > max(0, $owed['interest']) || $forgiven['charges'] > $charges) {
                throw new \DomainException('Only TZS '.number_format(max(0, $owed['interest'])).' of interest and TZS '.number_format($charges).' of fees and late charges are unpaid. No more than that can be forgiven.');
            }

            // Late charges are forgiven before fees.
            $penalty = max(0, round($owed['penalty'] - $forgiven['charges'], 2));
            $fees = round($charges - $forgiven['charges'] - $penalty, 2);
            $interest = round($owed['interest'] - $forgiven['interest'], 2);
            $fee = (float) ($terms['fee'] ?? 0);

            $restructure = LoanRestructure::create([
                'loan_id' => $loan->id, 'type' => $terms['type'], 'reason' => $terms['reason'], 'status' => 'Approved',
                'old_tenor' => $loan->tenor, 'new_tenor' => $terms['new_tenor'], 'old_interest_rate' => $loan->interest_rate, 'new_interest_rate' => $terms['new_interest_rate'],
                'old_outstanding' => $loan->outstandingBalance, 'new_principal' => $principal, 'fee' => $fee,
                'arrears_forgiven' => $forgiven['principal'], 'interest_forgiven' => $forgiven['interest'], 'charges_forgiven' => $forgiven['charges'],
                'interest_carried' => max(0, $interest), 'charges_carried' => round($fees + $penalty, 2),
                'approved_by' => $director->id, 'approved_at' => now(), 'created_by' => $director->id,
                'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id,
            ]);
            $before = ['tenor' => $loan->tenor, 'rate' => (float) $loan->interest_rate];
            $holiday = $terms['type'] === 'repayment_holiday' ? (int) $terms['holiday_installments'] : 0;

            $loan->update([
                'tenor' => $terms['new_tenor'],
                'interest_rate' => $terms['new_interest_rate'],
                'rate_margin' => app(BaseRates::class)->marginOf($loan, (float) $terms['new_interest_rate']),
                // Nothing is due during a holiday; its interest falls due with the first installment after it.
                'grace_period_principal' => $holiday,
                'grace_period_interest' => $holiday,
                'is_restructured' => true,
                'restructured_at' => now()->toDateString(),
                'restructure_count' => $loan->restructure_count + 1,
                'classification' => app(LoanClasses::class)->afterNewTerms($loan),
            ]);

            $this->schedules->close($loan);
            $last = (int) $loan->schedules()->max('installment_no');
            $this->schedules->build($loan, $principal, today());
            $new = $loan->schedules()->where('installment_no', '>', $last)->orderBy('installment_no')->get();
            $this->carry($new, $interest, $fees, $penalty);
            // The fee of the change is paid with the first new installment, and is income when it is paid.
            $new->first()->fees += $fee;
            $new->each(function (RepaymentSchedule $row): void {
                $row->total = round($row->principal + $row->interest + $row->fees, 2);
                $row->balance = $row->total;
                $row->save();
            });

            $this->journals->post($this->journals->forgiveness($loan, $restructure));
            AuditLog::record('RESTRUCTURE', $loan, $loan->loan_no, 'Restructured loan (tenor '.$before['tenor'].'->'.$terms['new_tenor'].', rate '.$before['rate'].'%->'.(float) $terms['new_interest_rate'].'%). '
                .'Carried over: interest '.number_format(max(0, $interest)).', charges '.number_format($fees + $penalty).'. Forgiven: principal '.number_format($forgiven['principal']).', interest '.number_format($forgiven['interest']).', charges '.number_format($forgiven['charges']).'.');
            app(Webhooks::class)->loan('loan.restructured', $loan);

            return $restructure;
        });
    }

    /** @param  Collection<int, RepaymentSchedule>  $rows */
    private function carry(Collection $rows, float $interest, float $fees, float $penalty): void
    {
        // Interest paid ahead of time counts for the first installments.
        foreach ($rows as $row) {
            if ($interest >= 0) {
                break;
            }
            $less = min((float) $row->interest, -$interest);
            $row->interest = round($row->interest - $less, 2);
            $interest = round($interest + $less, 2);
        }

        foreach (['interest' => max(0, $interest), 'fees' => $fees, 'penalty' => $penalty] as $part => $left) {
            foreach ($rows as $index => $row) {
                $piece = $index === $rows->count() - 1 ? $left : round($left / ($rows->count() - $index));
                $row->{$part} = round($row->{$part} + $piece, 2);
                if ($part === 'interest') {
                    $row->interest_brought = $piece;
                }
                $left = round($left - $piece, 2);
            }
        }
    }
}
