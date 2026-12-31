<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\RepaymentSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/** Writes the installments of a loan. The figures come from LoanScheduleCalculator, the days from WorkingDays. */
class LoanSchedules
{
    public function __construct(private readonly LoanScheduleCalculator $calculator, private readonly WorkingDays $days) {}

    /**
     * Without a start date (an application not yet paid out) the whole schedule is replaced and due dates
     * are left for the payout; with one, installments are added after those already there.
     */
    public function build(Loan $loan, float $amount, ?Carbon $start = null): void
    {
        if (! $start) {
            $loan->schedules()->delete();
        }
        $offset = (int) $loan->schedules()->max('installment_no');
        if ($offset === 0) {
            app(BaseRates::class)->refresh($loan, $start);
        }
        $terms = [...$loan->terms(), 'start' => $start];
        if ($offset > 0) {
            // A new schedule on a running loan starts from today; the first payment day and the down payment are behind it.
            $terms = [...$terms, 'first_due_on' => null, 'down_payment_pct' => 0];
        }
        $last = null;

        foreach ($this->calculator->rows($amount, $terms) as $row) {
            $last = $start ? $this->due($loan, $start, $row['period'], $terms) : null;

            RepaymentSchedule::create([
                'loan_id' => $loan->id,
                'installment_no' => $offset + $row['no'],
                // Interest of this installment accrues from here to the due date.
                'start_date' => $start ? ($loan->tenor_unit === 'days' ? $this->due($loan, $start, $row['from_period'], $terms) : $this->calculator->date($start, $row['from_period'], $loan->tenor_unit, $terms['first_due_on']))->toDateString() : null,
                'due_date' => $last?->toDateString(),
                'principal' => $row['principal'],
                'interest' => $row['interest'],
                'fees' => $row['fees'],
                'penalty' => 0,
                'total' => $row['total'],
                'balance' => $row['total'],
                'paid_total' => 0,
                'status' => 'Pending',
            ]);
        }

        if ($last) {
            $loan->update(['maturity_date' => $last->toDateString()]);
        }
    }

    /**
     * The installments as they would be if the loan were paid out on a day; nothing is saved.
     *
     * @return Collection<int, RepaymentSchedule>
     */
    public function draft(Loan $loan, float $amount, Carbon $start): Collection
    {
        $terms = [...$loan->terms(), 'start' => $start];

        return collect($this->calculator->rows($amount, $terms))->map(fn (array $row) => new RepaymentSchedule([
            'loan_id' => $loan->id, 'installment_no' => $row['no'], 'due_date' => $this->due($loan, $start, $row['period'], $terms)->toDateString(),
            'principal' => $row['principal'], 'interest' => $row['interest'], 'fees' => $row['fees'], 'total' => $row['total'], 'balance' => $row['total'],
        ]));
    }

    /** Keeps what was already paid on the current schedule and drops the rest, so a new one can take over what is owed. */
    public function close(Loan $loan): void
    {
        foreach ($loan->schedules()->get() as $schedule) {
            // What is unpaid is carried over, or forgiven, by NewTerms.
            if ($schedule->isFullyPaid()) {
                $schedule->update(['penalty' => $schedule->paid_penalty]);

                continue;
            }
            if ($schedule->paid_total <= 0) {
                $schedule->delete();

                continue;
            }
            $schedule->update([
                'principal' => $schedule->paid_principal,
                'interest' => $schedule->paid_interest,
                'fees' => $schedule->paid_fees,
                'penalty' => $schedule->paid_penalty,
                'due_date' => $schedule->due_date?->min(today())->toDateString(),
                'total' => $schedule->paid_principal + $schedule->paid_interest + $schedule->paid_fees,
                'balance' => 0,
                'status' => 'Paid',
                'paid_at' => $schedule->paid_at ?? now(),
            ]);
        }
    }

    /** @param  array<string, mixed>  $terms */
    private function due(Loan $loan, Carbon $start, int $period, array $terms): Carbon
    {
        $date = $this->calculator->date($start, $period, $loan->tenor_unit, $terms['first_due_on'] ?? null);

        if ($loan->tenor_unit === 'days' && $period > 0 && WorkingDays::settings((int) $loan->institution_id)['move'] !== 'keep') {
            [$from, $count] = ($terms['first_due_on'] ?? null) ? [$terms['first_due_on'], $period - 1] : [$start, $period];

            return $this->days->later($from, $count, (int) $loan->institution_id, $loan->branch_id);
        }

        // A down payment is due the day the loan is paid out.
        return $period === 0 ? $date : $this->days->shift($date, (int) $loan->institution_id, $loan->branch_id, $loan->tenor_unit);
    }
}
