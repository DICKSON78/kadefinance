<?php

namespace App\Support;

use Carbon\Carbon;

/** How often installments fall due: every month, every two weeks, every week or every day. */
class LoanPeriods
{
    /** Unit => [how it is said, one of them, in a year, the longest loan]. */
    private const UNITS = [
        'months' => ['Every month', 'month', 12, 120],
        'fortnights' => ['Every two weeks', 'two weeks', 26, 260],
        'weeks' => ['Every week', 'week', 52, 520],
        'days' => ['Every day', 'day', 365, 1095],
    ];

    /** @return array<string, string> Unit => how it is said. */
    public static function names(): array
    {
        return array_map(fn (array $unit) => $unit[0], self::UNITS);
    }

    public static function name(?string $unit): string
    {
        return self::of($unit)[0];
    }

    /** "month" or "two weeks": the time between two installments. */
    public static function one(?string $unit): string
    {
        return self::of($unit)[1];
    }

    public static function perYear(?string $unit): int
    {
        return self::of($unit)[2];
    }

    public static function perMonth(?string $unit): float
    {
        return self::of($unit)[2] / 12;
    }

    /** The most installments a loan may have: ten years, or three when they are daily. */
    public static function longest(?string $unit): int
    {
        return self::of($unit)[3];
    }

    public static function add(Carbon $date, int $periods, ?string $unit): Carbon
    {
        return match ($unit) {
            'fortnights' => $date->copy()->addWeeks($periods * 2),
            'weeks' => $date->copy()->addWeeks($periods),
            'days' => $date->copy()->addDays($periods),
            default => $date->copy()->addMonthsNoOverflow($periods),
        };
    }

    /** @return array{string, string, int, int} */
    private static function of(?string $unit): array
    {
        return self::UNITS[$unit] ?? self::UNITS['months'];
    }
}
