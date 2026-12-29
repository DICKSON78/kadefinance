<?php

namespace App\Support;

use Carbon\Carbon;

/** When something that comes round is due again. */
class Repeats
{
    /** The next time after `$last` that lies ahead; null when it happens only once. */
    public static function next(Carbon $last, string $repeats, ?Carbon $after = null): ?Carbon
    {
        $after ??= now();
        $next = $last->copy();
        for ($turn = 1; $next->lte($after); $turn++) {
            // Counted from the first day, so a month that is too short does not shift the ones after it.
            $next = match ($repeats) {
                'daily' => $last->copy()->addDays($turn),
                'weekly' => $last->copy()->addWeeks($turn),
                'fortnightly' => $last->copy()->addWeeks(2 * $turn),
                'monthly' => $last->copy()->addMonthsNoOverflow($turn),
                'quarterly' => $last->copy()->addMonthsNoOverflow(3 * $turn),
                'yearly' => $last->copy()->addYearsNoOverflow($turn),
                default => null,
            };
            if (! $next) {
                return null;
            }
        }

        return $next;
    }
}
