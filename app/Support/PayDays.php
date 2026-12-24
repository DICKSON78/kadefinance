<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use Carbon\CarbonImmutable;

/** The working days of a month an employee is paid for. A day without an attendance entry counts as worked. */
readonly class PayDays
{
    private function __construct(public int $working, public float $unpaid, public int $leave) {}

    public static function of(PayrollEmployee $employee, CarbonImmutable $month): self
    {
        $first = $month->startOfMonth();
        $last = $month->endOfMonth()->startOfDay();
        $absent = $employee->attendances()->where('status', 'Absent')
            ->whereDate('day', '>=', $first)->whereDate('day', '<=', $last)
            ->pluck('day')->map->toDateString()->flip();
        $leaves = $employee->leaves->where('status', 'Approved');
        $working = $onLeave = 0;
        $unpaid = 0.0;

        for ($day = $first; $day <= $last; $day = $day->addDay()) {
            if ($day->isWeekend()) {
                continue;
            }

            $date = $day->toDateString();
            $working++;
            $leave = $leaves->first(fn (PayrollLeave $leave) => $leave->leave_from->toDateString() <= $date && $leave->leave_to->toDateString() >= $date);

            if ($employee->joining_date?->toDateString() > $date || ($employee->exit_date && $employee->exit_date->toDateString() < $date)) {
                $unpaid++;
            } elseif ($leave) {
                $onLeave++;
                $unpaid += 1 - LeaveRules::payOn($employee, $leave, $day);
            } elseif ($absent->has($date)) {
                $unpaid++;
            }
        }

        return new self($working, $unpaid, $onLeave);
    }

    public function paid(): float
    {
        return $this->working - $this->unpaid;
    }
}
