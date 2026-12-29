<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** Interest of money that lies still: simple, or added to the amount every so many months. */
class DepositInterest
{
    public const COMPOUNDING = ['none' => 'Only at the end', 'monthly' => 'Every month', 'quarterly' => 'Every three months', 'annually' => 'Every year'];

    public const MONTHS = ['monthly' => 1, 'quarterly' => 3, 'annually' => 12];

    /** Not rounded, so that many amounts can be added up first. */
    public static function earned(float $amount, float $yearlyRate, CarbonInterface $from, CarbonInterface $to, string $compounding = 'none', int $daysInYear = 365): float
    {
        if ($to->lte($from) || $amount <= 0) {
            return 0.0;
        }
        $rate = $yearlyRate / 100;
        $worth = $amount;
        $day = $from->toImmutable();
        if ($months = self::MONTHS[$compounding] ?? 0) {
            for ($count = 1; ($next = $from->toImmutable()->addMonthsNoOverflow($months * $count))->lte($to); $count++) {
                $worth *= 1 + $rate * $months / 12;
                $day = $next;
            }
        }

        return $worth * (1 + $rate * (int) $day->diffInDays($to) / $daysInYear) - $amount;
    }
}
