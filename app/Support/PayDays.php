<?php

namespace App\Support;

use App\Models\Holiday;
use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use Carbon\CarbonImmutable;

/** The working days of a month an employee is paid for. A day without an attendance entry counts as worked. */
readonly class PayDays
{
    private function __construct(public int $working, public float $unpaid, public int $leave, public float $basic) {}

    public static function of(PayrollEmployee $employee, CarbonImmutable $month): self
    {
        $first = $month->startOfMonth();
        $last = $month->endOfMonth()->startOfDay();
        $absent = $employee->attendances()->where('status', 'Absent')
            ->whereDate('day', '>=', $first)->whereDate('day', '<=', $last)
            ->pluck('day')->map->toDateString()->flip();
        $holidays = $absent->isEmpty() ? collect() : Holiday::withoutGlobalScopes()->where('institution_id', $employee->institution_id)->whereDate('starts_on', '<=', $last)->whereDate('ends_on', '>=', $first)
            ->where(fn ($query) => $query->whereNull('branch_id')->orWhere('branch_id', $employee->branch_id))->get();
        $week = $employee->work_days ?? PayRules::settings($employee->institution_id)['week'];
        $leaves = $employee->leaves->where('status', 'Approved');
        $working = $onLeave = $employed = 0;
        $unpaid = $earned = 0.0;

        for ($day = $first; $day <= $last; $day = $day->addDay()) {
            if ($day->dayOfWeekIso > $week) {
                continue;
            }

            $date = $day->toDateString();
            $working++;
            if ($employee->joining_date?->toDateString() > $date || ($employee->exit_date && $employee->exit_date->toDateString() < $date)) {
                $unpaid++;

                continue;
            }
            // A raise in the middle of the month counts from its own day.
            $employed++;
            $earned += $employee->basicOn($day);
            $leave = $leaves->first(fn (PayrollLeave $leave) => $leave->leave_from->toDateString() <= $date && $leave->leave_to->toDateString() >= $date);

            if ($leave) {
                $onLeave++;
                $unpaid += 1 - LeaveRules::payOn($employee, $leave, $day);
            } elseif ($absent->has($date) && ! $holidays->contains(fn (Holiday $holiday) => $holiday->starts_on->toDateString() <= $date && $holiday->ends_on->toDateString() >= $date)) {
                $unpaid++;
            }
        }

        return new self($working, $unpaid, $onLeave, $employed > 0 ? round($earned / $employed, 2) : $employee->basicOn($last));
    }

    public function paid(): float
    {
        return $this->working - $this->unpaid;
    }

    /** The part of the month that is paid. */
    public function share(): float
    {
        return $this->working > 0 ? $this->paid() / $this->working : 1.0;
    }
}
