<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The loan portfolio as it stood on any date: the principal still owed on each loan and how many
 * days late it was. Interest that has not been earned is not an asset, so it is left out.
 */
class LoanBook
{
    /**
     * Every loan that was running at the end of a date.
     *
     * @param  list<string>  $with  Relations of the loan the caller will read.
     * @return Collection<int, array{loan: Loan, principal: float, days: int}>
     */
    public function at(\DateTimeInterface|string $date, array $with = []): Collection
    {
        $date = CarbonImmutable::parse($date)->startOfDay();

        return $this->loans($date, $with)->map(fn (Loan $loan) => $this->position($loan, $date))
            ->filter(fn (?array $position) => $position && $position['principal'] > 0)->values();
    }

    /**
     * Portfolio, principal at risk (one installment late makes the whole loan late) and number of loans, for each date.
     *
     * @param  array<string, CarbonImmutable>  $dates
     * @return array<string, array{portfolio: float, par1: float, par30: float, loans: int}>
     */
    public function totals(array $dates): array
    {
        $totals = array_fill_keys(array_keys($dates), ['portfolio' => 0.0, 'par1' => 0.0, 'par30' => 0.0, 'loans' => 0]);

        $this->query(max($dates))->with($this->relations(min($dates)))->lazyById(200)->each(function (Loan $loan) use ($dates, &$totals): void {
            foreach ($dates as $key => $date) {
                $position = $this->position($loan, $date);
                if (! $position || $position['principal'] <= 0) {
                    continue;
                }
                $totals[$key]['loans']++;
                $totals[$key]['portfolio'] += $position['principal'];
                $totals[$key]['par1'] += $position['days'] > 0 ? $position['principal'] : 0;
                $totals[$key]['par30'] += $position['days'] > 30 ? $position['principal'] : 0;
            }
        });

        return $totals;
    }

    /**
     * Each loan with where it stood on every date, one loan at a time.
     *
     * @param  array<int, CarbonImmutable>  $dates
     * @param  callable(Loan, array<int, array{loan: Loan, principal: float, days: int}>): void  $look
     */
    public function follow(array $dates, callable $look): void
    {
        $this->query(max($dates))->with($this->relations(min($dates)))->lazyById(200)->each(function (Loan $loan) use ($dates, $look): void {
            $look($loan, array_filter(array_map(fn (CarbonImmutable $date) => $this->position($loan, $date), $dates), fn (?array $position) => $position && $position['principal'] > 0));
        });
    }

    /** @return array{loan: Loan, principal: float, days: int}|null Null when the loan was not running on that date. */
    private function position(Loan $loan, CarbonImmutable $date): ?array
    {
        if ($loan->disbursement_date?->gt($date) || $loan->closed_date?->lte($date) || $loan->written_off_at?->lte($date)) {
            return null;
        }

        $schedules = $loan->schedules;
        if ($schedules->isEmpty()) {
            $paid = $loan->repayments->filter(fn (LoanRepayment $payment) => $payment->payment_date->lte($date))->sum('principal');

            return ['loan' => $loan, 'principal' => round(max(0, ($loan->disbursed_amount ?? $loan->applied_amount) - $paid), 2), 'days' => 0];
        }

        $later = $loan->repayments->filter(fn (LoanRepayment $payment) => $payment->payment_date->gt($date))->sortBy('sequence');
        $forgivenLater = (float) $loan->restructures->filter(fn ($restructure) => $restructure->approved_at?->gt($date->endOfDay()))->sum('arrears_forgiven');
        // Installments cancelled by a write-off were still owed before it.
        $addedLater = $loan->adjustments->filter(fn (LoanAdjustment $change) => ! $change->cancelled_at && $change->happened_on->gt($date));
        $principal = $schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->principal - $schedule->paid_principal)
            + $later->sum('principal') + $forgivenLater - $addedLater->sum('principal_change');
        $later = $later->concat($addedLater)->sortBy('sequence')->values();

        return ['loan' => $loan, 'principal' => round(max(0, $principal), 2), 'days' => $this->daysLate($schedules, $later, $date)];
    }

    /**
     * Each payment keeps what the installments looked like before it, so the first payment
     * after the date tells what was unpaid on it.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @param  Collection<int, LoanRepayment|LoanAdjustment>  $later
     */
    private function daysLate(Collection $schedules, Collection $later, CarbonImmutable $date): int
    {
        $before = $later->first()?->state_before['schedules'] ?? [];

        $since = $schedules->filter(function (RepaymentSchedule $schedule) use ($before): bool {
            $then = $before[$schedule->id] ?? null;

            return $then
                ? $then['principal'] + $then['interest'] + $then['fees'] - $then['paid_principal'] - $then['paid_interest'] - $then['paid_fees'] > 0
                : ! $schedule->isFullyPaid();
        })->whereNotNull('due_date')->min('due_date');

        return $since && $since->lt($date) ? (int) $since->diffInDays($date) : 0;
    }

    /**
     * @param  list<string>  $with
     * @return Collection<int, Loan>
     */
    private function loans(CarbonImmutable $date, array $with): Collection
    {
        return $this->query($date)->with([...$this->relations($date), ...$with])->get();
    }

    /** @return Builder<Loan> */
    private function query(CarbonImmutable $date): Builder
    {
        return Loan::query()->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])
            ->where(fn (Builder $query) => $query->whereNull('disbursement_date')->orWhereDate('disbursement_date', '<=', $date))
            // A loan with no closing date but marked as finished cannot be placed in time.
            ->where(fn (Builder $query) => $query->whereIn('status', ['Disbursed', 'Active'])
                ->orWhereNotNull('closed_date')->orWhereNotNull('written_off_at'));
    }

    /** @return array<string|int, mixed> */
    private function relations(CarbonImmutable $since): array
    {
        return [
            'schedules',
            // Only loans without a schedule need the earlier payments, and those have no saved state.
            'repayments' => fn ($query) => $query->select('id', 'loan_id', 'sequence', 'payment_date', 'principal', 'state_before')
                ->where(fn ($payments) => $payments->whereDate('payment_date', '>', $since)
                    ->orWhereDoesntHave('loan.schedules')),
            'restructures:id,loan_id,approved_at,arrears_forgiven',
            'adjustments:id,loan_id,sequence,happened_on,principal_change,state_before,cancelled_at',
        ];
    }
}
