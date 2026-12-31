<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\RepaymentSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * What each kind of change does to the installments. It only works on the rows it is given and
 * returns any new ones; RepaymentService keeps the order of events, the state before and the books.
 */
class LoanAdjustments
{
    private const PARTS = ['principal', 'interest', 'fees', 'penalty'];

    public function __construct(private readonly LoanScheduleCalculator $calculator, private readonly WorkingDays $days) {}

    /**
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @return Collection<int, RepaymentSchedule> The installments after the change, new ones included, none saved yet.
     */
    public function apply(Loan $loan, LoanAdjustment $change, Collection $schedules): Collection
    {
        $date = $change->happened_on->copy()->startOfDay();
        $change->principal_change = in_array($change->kind, [LoanAdjustment::PAYOUT, LoanAdjustment::CHARGEBACK, LoanAdjustment::CORRECTION], true) ? $change->amount : 0;

        return match ($change->kind) {
            LoanAdjustment::WAIVER => $this->waive($change, $schedules),
            LoanAdjustment::SPREAD => $this->spread($schedules, $date),
            LoanAdjustment::EXTEND => $this->extend($loan, $schedules, $date, (int) $change->installments),
            LoanAdjustment::RATE => $this->newRate($loan, $schedules, $date, (float) $change->rate),
            LoanAdjustment::PAYOUT => $this->payOut($loan, $schedules, $date, (float) $change->amount),
            LoanAdjustment::CHARGEBACK, LoanAdjustment::CORRECTION => $this->addPrincipal($loan, $schedules, $date, (float) $change->amount),
            LoanAdjustment::RESTATE => $this->restate($loan, $change, $schedules),
            LoanAdjustment::SOLD, LoanAdjustment::BOUGHT_BACK => $schedules,
            default => throw new \LogicException("Unknown change {$change->kind}."),
        };
    }

    /**
     * What is unpaid is owed in the currency of the loan, so in shillings it moves with the rate. What was paid stays as it was paid.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     */
    private function restate(Loan $loan, LoanAdjustment $change, Collection $schedules): Collection
    {
        $factor = (float) $change->fx_rate / (float) $loan->fx_rate;
        $moved = 0.0;
        // Whole shillings on each installment, without losing any over all of them.
        $exact = $given = array_fill_keys(self::PARTS, 0.0);
        foreach ($schedules as $row) {
            $interest = (float) $row->interest;
            foreach (self::PARTS as $part) {
                $before = (float) $row->{$part};
                $exact[$part] += ($before - $row->{'paid_'.$part}) * $factor;
                $piece = $before > $row->{'paid_'.$part} ? round($exact[$part] - $given[$part]) : 0.0;
                $given[$part] += $piece;
                $row->{$part} = round($row->{'paid_'.$part} + $piece, 2);
                $moved += $part === 'principal' ? $row->principal - $before : 0;
            }
            $row->interest_brought = $interest > 0 ? round($row->interest_brought * $row->interest / $interest, 2) : $row->interest_brought;
        }
        $change->principal_change = round($moved, 2);

        return $schedules;
    }

    /** @param  Collection<int, RepaymentSchedule>  $schedules */
    private function waive(LoanAdjustment $change, Collection $schedules): Collection
    {
        $left = (float) $change->amount;
        foreach ($schedules as $row) {
            $take = min($left, max(0, round($row->{$change->part} - $row->{'paid_'.$change->part}, 2)));
            $row->{$change->part} = round($row->{$change->part} - $take, 2);
            $left = round($left - $take, 2);
        }
        if ($left > 0) {
            throw new \DomainException('Only TZS '.number_format((float) $change->amount - $left).' of this is unpaid.');
        }

        return $schedules;
    }

    /** @param  Collection<int, RepaymentSchedule>  $schedules */
    private function spread(Collection $schedules, Carbon $date): Collection
    {
        [$late, $coming] = $this->splitAt($schedules, $date);
        if ($coming->isEmpty()) {
            throw new \DomainException('No installments are left to share the late amounts over. Move them to new installments instead.');
        }
        $this->share($this->takeOff($late), $coming->values());

        return $schedules;
    }

    /** @param  Collection<int, RepaymentSchedule>  $schedules */
    private function extend(Loan $loan, Collection $schedules, Carbon $date, int $count): Collection
    {
        [$late] = $this->splitAt($schedules, $date);
        $amounts = $this->takeOff($late);
        // On a loan that is already over, the new time runs from today.
        $from = $schedules->max('due_date')->max($date)->copy();
        $new = collect(range(1, $count))->map(fn (int $number) => $this->row($loan, $schedules, $number, $this->calculator->date($from, $number - 1, $loan->tenor_unit), $this->calculator->date($from, $number, $loan->tenor_unit)));
        $this->share($amounts, $new);

        return $schedules->concat($new);
    }

    /**
     * A further payout has the terms of the loan for the installments that are still to come.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     */
    private function payOut(Loan $loan, Collection $schedules, Carbon $date, float $amount): Collection
    {
        $coming = $schedules->filter(fn (RepaymentSchedule $row) => $row->due_date->gt($date))->values();
        if ($coming->isEmpty()) {
            throw new \DomainException('No installments are left on this loan. Give a new loan instead.');
        }
        $rows = $this->calculator->rows($amount, [...$loan->terms(), 'tenor' => $coming->count(), 'grace_period_principal' => 0, 'grace_period_interest' => 0, 'down_payment_pct' => 0, 'installment_fee' => 0, 'installment_fee_pct' => 0,
            'start' => $date, 'first_due_on' => $coming->first()->due_date->copy(), 'broken_interest' => true]);
        foreach ($rows as $row) {
            $coming[$row['period'] - 1]->principal += $row['principal'];
            $coming[$row['period'] - 1]->interest += $row['interest'];
        }

        return $schedules;
    }

    /**
     * Interest counted up to the day stays at the old rate. From then on the principal still to come has new installments at the new one.
     *
     * @param  Collection<int, RepaymentSchedule>  $schedules
     */
    private function newRate(Loan $loan, Collection $schedules, Carbon $date, float $rate): Collection
    {
        $coming = $schedules->filter(fn (RepaymentSchedule $row) => $row->due_date->gt($date) && $row->unpaid() > 0)->values();
        $principal = round($coming->sum(fn (RepaymentSchedule $row) => $row->principal - $row->paid_principal), 2);
        if ($coming->isEmpty() || $principal <= 0) {
            return $schedules;
        }
        $earned = $coming->map(fn (RepaymentSchedule $row) => max((float) $row->paid_interest, $row->interestEarnedBy($date)));

        if ($loan->interest_method === 'flat') {
            $old = (float) $loan->interest_rate;
            foreach ($coming as $index => $row) {
                $rest = $old > 0 ? ($row->interest - $earned[$index]) * $rate / $old
                    : (float) $loan->disbursed_amount * $this->calculator->periodRate([...$loan->terms(), 'interest_rate' => $rate]) * (1 - ($row->start_date?->lt($date) ? $row->start_date->diffInDays($date) / max(1, $row->start_date->diffInDays($row->due_date)) : 0));
                $row->interest = round($earned[$index] + max(0, $rest));
            }

            return $schedules;
        }

        // Installments that ask no principal yet keep asking none.
        $grace = $coming->takeWhile(fn (RepaymentSchedule $row) => $row->principal <= $row->paid_principal)->count();
        $rows = $this->calculator->rows($principal, [...$loan->terms(), 'interest_rate' => $rate, 'tenor' => $coming->count(), 'grace_period_principal' => $grace, 'grace_period_interest' => 0, 'down_payment_pct' => 0,
            'installment_fee' => 0, 'installment_fee_pct' => 0, 'start' => $date, 'first_due_on' => $coming->first()->due_date->copy(), 'broken_interest' => true]);
        foreach ($coming as $index => $row) {
            $row->principal = $row->paid_principal;
            $row->interest = $earned[$index];
        }
        foreach ($rows as $new) {
            $coming[$new['period'] - 1]->principal += $new['principal'];
            $coming[$new['period'] - 1]->interest += $new['interest'];
        }

        return $schedules;
    }

    /** @param  Collection<int, RepaymentSchedule>  $schedules */
    private function addPrincipal(Loan $loan, Collection $schedules, Carbon $date, float $amount): Collection
    {
        $row = $schedules->first(fn (RepaymentSchedule $row) => $row->due_date->gte($date));
        if (! $row) {
            $row = $this->row($loan, $schedules, 1, $date, $this->calculator->date($date, 1, $loan->tenor_unit));
            $schedules = $schedules->concat([$row]);
        }
        $row->principal += $amount;

        return $schedules;
    }

    /**
     * @param  Collection<int, RepaymentSchedule>  $schedules
     * @return array{Collection<int, RepaymentSchedule>, Collection<int, RepaymentSchedule>} Unpaid and late, and still to come.
     */
    private function splitAt(Collection $schedules, Carbon $date): array
    {
        $late = $schedules->filter(fn (RepaymentSchedule $row) => $row->due_date->lt($date) && ($row->unpaid() > 0 || $row->penalty > $row->paid_penalty));
        if ($late->isEmpty()) {
            throw new \DomainException('Nothing is late on this loan.');
        }

        return [$late, $schedules->filter(fn (RepaymentSchedule $row) => $row->due_date->gte($date))];
    }

    /**
     * Leaves on each installment only what was paid on it.
     *
     * @param  Collection<int, RepaymentSchedule>  $late
     * @return array<string, float>
     */
    private function takeOff(Collection $late): array
    {
        $amounts = array_fill_keys(self::PARTS, 0.0);
        foreach ($late as $row) {
            foreach (self::PARTS as $part) {
                $amounts[$part] = round($amounts[$part] + $row->{$part} - $row->{'paid_'.$part}, 2);
                $row->{$part} = $row->{'paid_'.$part};
            }
        }

        return $amounts;
    }

    /**
     * @param  array<string, float>  $amounts
     * @param  Collection<int, RepaymentSchedule>  $over
     */
    private function share(array $amounts, Collection $over): void
    {
        foreach ($amounts as $part => $left) {
            foreach ($over as $index => $row) {
                $piece = $index === $over->count() - 1 ? $left : round($left / ($over->count() - $index));
                $row->{$part} = round($row->{$part} + $piece, 2);
                if ($part === 'interest') {
                    $row->interest_brought = round($row->interest_brought + $piece, 2);
                }
                $left = round($left - $piece, 2);
            }
        }
    }

    /** @param  Collection<int, RepaymentSchedule>  $schedules */
    private function row(Loan $loan, Collection $schedules, int $number, Carbon $start, Carbon $due): RepaymentSchedule
    {
        return new RepaymentSchedule([
            'loan_id' => $loan->id, 'installment_no' => (int) $schedules->max('installment_no') + $number, 'start_date' => $start->toDateString(),
            'due_date' => $this->days->shift($due, (int) $loan->institution_id, $loan->branch_id, $loan->tenor_unit)->toDateString(),
            'principal' => 0, 'interest' => 0, 'interest_brought' => 0, 'fees' => 0, 'penalty' => 0, 'paid_principal' => 0, 'paid_interest' => 0, 'paid_fees' => 0, 'paid_penalty' => 0,
        ]);
    }
}
