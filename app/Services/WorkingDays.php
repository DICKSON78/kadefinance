<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanPause;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Support\LoanPeriods;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The days an institution works, and what happens to an installment that falls on another day. Only the date moves; the interest stays. */
class WorkingDays
{
    public const SETTING = 'working_days';

    public const MOVES = ['next' => 'The next working day', 'previous' => 'The working day before', 'with_next' => 'The day of the next installment', 'keep' => 'The date stays'];

    /** @var array<int, Collection<int, Holiday>> */
    private array $holidays = [];

    /** @return array{days: list<int>, move: string} Days run from 1 for Monday to 7 for Sunday. */
    public static function settings(int $institutionId): array
    {
        return [...['days' => [1, 2, 3, 4, 5, 6, 7], 'move' => 'next'], ...(json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [])];
    }

    public function isWorking(Carbon $date, int $institutionId, ?int $branchId): bool
    {
        $day = $date->toDateString();

        return in_array($date->dayOfWeekIso, self::settings($institutionId)['days'], true) && ! $this->holidaysOf($institutionId)
            ->contains(fn (Holiday $holiday) => ($holiday->branch_id === null || $holiday->branch_id === $branchId) && $holiday->starts_on->toDateString() <= $day && $holiday->ends_on->toDateString() >= $day);
    }

    /** The day an installment is due when its own day is not worked. */
    public function shift(Carbon $date, int $institutionId, ?int $branchId, ?string $unit = 'months'): Carbon
    {
        $move = self::settings($institutionId)['move'];
        if ($move === 'keep' || $this->isWorking($date, $institutionId, $branchId)) {
            return $date;
        }
        $moved = $move === 'with_next' ? LoanPeriods::add($date, 1, $unit) : $date->copy();
        for ($tries = 0; $tries < 60 && ! $this->isWorking($moved, $institutionId, $branchId); $tries++) {
            $move === 'previous' ? $moved->subDay() : $moved->addDay();
        }

        return $moved;
    }

    /** The day so many working days later. A loan paid every day rests on the days nobody works, so two payments never meet on one day. */
    public function later(Carbon $date, int $days, int $institutionId, ?int $branchId): Carbon
    {
        $day = $date->copy();
        for ($found = 0, $tries = 0; $found < $days && $tries < $days * 7 + 60; $tries++) {
            $found += $this->isWorking($day->addDay(), $institutionId, $branchId) ? 1 : 0;
        }

        return $day;
    }

    /** Moves the installments of running loans that fall on a new holiday. Returns how many moved. */
    public function moveInstallments(Holiday $holiday): int
    {
        unset($this->holidays[$holiday->institution_id]);
        $rows = RepaymentSchedule::withoutGlobalScopes()->whereDate('due_date', '>=', max($holiday->starts_on, today()))->whereDate('due_date', '<=', $holiday->ends_on)->where('balance', '>', 0)
            ->whereIn('loan_id', Loan::withoutGlobalScopes()->where('institution_id', $holiday->institution_id)->whereIn('status', ['Disbursed', 'Active'])->when($holiday->branch_id, fn ($query) => $query->where('branch_id', $holiday->branch_id))->select('id'))->get();
        $moved = 0;

        foreach ($rows->groupBy('loan_id') as $loanId => $installments) {
            $moved += DB::transaction(function () use ($loanId, $installments): int {
                $loan = Loan::withoutGlobalScopes()->whereKey($loanId)->lockForUpdate()->firstOrFail();
                $new = [];
                foreach ($installments as $row) {
                    $date = $this->shift($row->due_date->copy(), (int) $loan->institution_id, $loan->branch_id, $loan->tenor_unit);
                    if (! $date->isSameDay($row->due_date)) {
                        $new[$row->id] = [$row->due_date->toDateString(), $date->toDateString()];
                        $row->update(['due_date' => $date->toDateString()]);
                    }
                }
                if ($new !== []) {
                    $this->remember($loan->id, $new);
                    $loan->update(['maturity_date' => $loan->schedules()->withoutGlobalScopes()->max('due_date')]);
                }

                return count($new);
            });
        }

        return $moved;
    }

    /**
     * A payment that is reversed puts the installments back to what they were, so the new date belongs there too.
     *
     * @param  array<int, array{string, string}>  $dates  Installment id => old and new date.
     */
    private function remember(int $loanId, array $dates): void
    {
        foreach ([LoanRepayment::class, LoanPause::class, LoanAdjustment::class] as $model) {
            foreach ($model::withoutGlobalScopes()->where('loan_id', $loanId)->whereNotNull('state_before')->get() as $event) {
                $state = $event->state_before;
                foreach ($dates as $id => [$old, $new]) {
                    if (str_starts_with((string) ($state['schedules'][$id]['due_date'] ?? ''), $old)) {
                        $state['schedules'][$id]['due_date'] = $new;
                    }
                }
                $event->update(['state_before' => $state]);
            }
        }
    }

    /** @return Collection<int, Holiday> */
    private function holidaysOf(int $institutionId): Collection
    {
        return $this->holidays[$institutionId] ??= Holiday::withoutGlobalScopes()->where('institution_id', $institutionId)->get();
    }
}
