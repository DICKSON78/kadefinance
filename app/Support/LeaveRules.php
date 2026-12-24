<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Leave as the Employment and Labour Relations Act (Cap. 366, ss. 30-34) grants it.
 * Days are consecutive days, weekends and holidays included, within a cycle
 * counted from the day the employee started.
 */
class LeaveRules
{
    /** @var array<string, array{days: int|null, months: int, paid: bool, gender?: string}> */
    public const TYPES = [
        'Annual' => ['days' => 28, 'months' => 12, 'paid' => true],
        'Sick' => ['days' => 126, 'months' => 36, 'paid' => true],
        'Maternity' => ['days' => 84, 'months' => 36, 'paid' => true, 'gender' => 'Female'],
        'Maternity, more than one child' => ['days' => 100, 'months' => 36, 'paid' => true, 'gender' => 'Female'],
        'Paternity' => ['days' => 3, 'months' => 36, 'paid' => true, 'gender' => 'Male'],
        'Paternity, premature birth' => ['days' => 7, 'months' => 36, 'paid' => true, 'gender' => 'Male'],
        'Compassionate' => ['days' => 4, 'months' => 36, 'paid' => true],
        'Study' => ['days' => null, 'months' => 12, 'paid' => true],
        'Unpaid' => ['days' => null, 'months' => 12, 'paid' => false],
    ];

    /** Sick leave is on full pay for this many days of a cycle, then on half pay. */
    private const SICK_FULL_PAY_DAYS = 63;

    /** The longest unpaid leave an employer may grant on one application. */
    public const UNPAID_LIMIT = 30;

    /** @return array{CarbonImmutable, CarbonImmutable} First and last day of the cycle a date falls in. */
    public static function cycle(PayrollEmployee $employee, string $type, CarbonInterface $on): array
    {
        $months = self::TYPES[$type]['months'] ?? 12;
        $on = CarbonImmutable::parse($on)->startOfDay();
        $start = CarbonImmutable::parse($employee->joining_date ?? $on->startOfYear())->startOfDay();

        while ($start->addMonthsNoOverflow($months) <= $on) {
            $start = $start->addMonthsNoOverflow($months);
        }

        return [$start, $start->addMonthsNoOverflow($months)->subDay()];
    }

    /**
     * Days of a type already taken in the cycle of a date.
     *
     * @param  list<string>  $statuses
     */
    public static function used(PayrollEmployee $employee, string $type, CarbonInterface $on, array $statuses = ['Approved'], ?int $except = null): int
    {
        [$start, $end] = self::cycle($employee, $type, $on);

        return $employee->leaves->where('leave_type', $type)->whereIn('status', $statuses)->where('id', '!=', $except)
            ->sum(fn (PayrollLeave $leave) => self::overlap($leave, $start, $end));
    }

    /** @return array<string, array{days: int, used: int, left: int, ends: CarbonImmutable}> Types with a limit that this employee can take. */
    public static function balances(PayrollEmployee $employee, ?CarbonInterface $on = null): array
    {
        $on ??= today();

        return collect(self::TYPES)
            ->filter(fn (array $rule, string $type) => $rule['days'] !== null && self::allows($employee, $type))
            ->map(function (array $rule, string $type) use ($employee, $on): array {
                $used = self::used($employee, $type, $on);

                return ['days' => $rule['days'], 'used' => $used, 'left' => max(0, $rule['days'] - $used), 'ends' => self::cycle($employee, $type, $on)[1]];
            })->all();
    }

    public static function allows(PayrollEmployee $employee, string $type): bool
    {
        $gender = self::TYPES[$type]['gender'] ?? null;

        return $gender === null || ! $employee->gender || strcasecmp($employee->gender, $gender) === 0;
    }

    /** The part of a day's pay that stays while on this leave: 1, 0.5 or 0. */
    public static function payOn(PayrollEmployee $employee, PayrollLeave $leave, CarbonInterface $day): float
    {
        if (! (self::TYPES[$leave->leave_type]['paid'] ?? false)) {
            return 0.0;
        }
        if ($leave->leave_type !== 'Sick') {
            return 1.0;
        }

        [$start] = self::cycle($employee, 'Sick', $day);
        $sickDays = $employee->leaves->where('leave_type', 'Sick')->where('status', 'Approved')
            ->sum(fn (PayrollLeave $sick) => self::overlap($sick, $start, $day));

        return $sickDays <= self::SICK_FULL_PAY_DAYS ? 1.0 : 0.5;
    }

    private static function overlap(PayrollLeave $leave, CarbonInterface $start, CarbonInterface $end): int
    {
        $from = max($leave->leave_from->toDateString(), $start->toDateString());
        $to = min($leave->leave_to->toDateString(), $end->toDateString());

        return $from > $to ? 0 : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }
}
