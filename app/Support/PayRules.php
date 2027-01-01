<?php

namespace App\Support;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\PayrollEmployee;
use Carbon\CarbonImmutable;

/** What the law fixes about pay, and what the institution chooses about it. */
class PayRules
{
    public const SETTING = 'payroll';

    /**
     * Lowest monthly pay in the private sector from 1 January 2026, for 45 hours a week
     * (Labour Institutions (Minimum Wage for Private Sector) Order, GN 605A of 2025).
     *
     * @var array<string, array{string, int}>
     */
    public const MINIMUM = [
        'micro' => ['Micro credit companies', 699000],
        'insurance' => ['Insurance companies', 699700],
        'community' => ['Community banks', 698400],
        'bank' => ['Commercial banks', 733000],
        'finance' => ['Other financial services', 699500],
        'other' => ['A sector not named in the order', 175000],
    ];

    public const MINIMUM_SINCE = '2026-01';

    /** Yearly value of a car lent to an employee: largest engine in cc => under five years old, older (Fifth Schedule of the Income Tax Act). */
    public const CARS = [1000 => [250000, 125000], 2000 => [500000, 250000], 3000 => [1000000, 500000], PHP_INT_MAX => [1500000, 750000]];

    /** Flat tax on the pay of somebody who does not live in Tanzania, and on a second job. */
    public const NON_RESIDENT_RATE = 15;

    public const SECONDARY_RATE = 30;

    /** Most that may be taken from pay for loss or damage (Cap. 366, s. 28(2)(e)). */
    public const LOSS_SHARE = 0.25;

    public const TRAVEL_MONTHS = 24;

    /** Somebody who takes home less than this part of the pay is pointed out. A caution, not a limit of the law. */
    public const LOW_NET = 0.3333;

    /** Most hours of ordinary work in a day (Cap. 366, s. 19(2)(c)). */
    public const DAY_HOURS = 9;

    /** @return array{week: int, sector: string, loan_rate: ?float, heslb_day: int, advance_times: float, advance_part: int, rest_minutes: int, slip_email: bool, slip_sms: bool, slip_language: string} */
    public static function settings(?int $institutionId): array
    {
        $saved = $institutionId ? json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [] : [];

        return [...['week' => 5, 'sector' => null, 'loan_rate' => null, 'heslb_day' => 15, 'advance_times' => 3.0, 'advance_part' => 50, 'rest_minutes' => 60, 'slip_email' => true, 'slip_sms' => false, 'slip_language' => 'en'], ...$saved,
            'sector' => $saved['sector'] ?? ($institutionId && Institution::find($institutionId)?->isInsurer() ? 'insurance' : 'micro')];
    }

    /** @param  array{week: int, sector: string, loan_rate: ?float, heslb_day: int, advance_times: float, advance_part: int, rest_minutes: int, slip_email: bool, slip_sms: bool, slip_language: string}  $settings */
    public static function save(int $institutionId, array $settings): void
    {
        InstitutionSetting::setValue($institutionId, self::SETTING, (string) json_encode($settings));
    }

    /** Lowest pay for the hours this employee works, or null before the order began. */
    public static function minimumFor(PayrollEmployee $employee, string $month, ?string $sector = null): ?float
    {
        if ($month < self::MINIMUM_SINCE || $employee->employment_type === 'Intern') {
            return null;
        }
        $sector ??= self::settings($employee->institution_id)['sector'];
        $hours = $employee->weekly_hours > 0 ? min(45, $employee->weekly_hours) : 45;

        return round((self::MINIMUM[$sector] ?? self::MINIMUM['other'])[1] * $hours / 45, 2);
    }

    /** The last day to hand over what was kept back from the salaries of a month. */
    public static function dueOn(string $body, string $month, int $heslbDay = 15): CarbonImmutable
    {
        $next = CarbonImmutable::parse($month.'-01')->addMonthNoOverflow();

        return match ($body) {
            'tra' => $next->day(7),
            'heslb' => $next->day(min($heslbDay, $next->daysInMonth)),
            default => $next->endOfMonth()->startOfDay(),
        };
    }

    public static function car(int $engine, int $madeIn, int $year): float
    {
        foreach (self::CARS as $most => [$new, $old]) {
            if ($engine <= $most) {
                return $year - $madeIn < 5 ? $new : $old;
            }
        }

        return 0.0;
    }
}
