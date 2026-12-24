<?php

namespace App\Support;

class Money
{
    /** A headline amount: "TZS 19.80M". Tables show the full figure instead. */
    public static function short(float|int|string|null $amount): string
    {
        $amount = (float) $amount;
        $size = abs($amount);

        return 'TZS '.match (true) {
            $size >= 1e9 => number_format($amount / 1e9, 2).'B',
            $size >= 1e6 => number_format($amount / 1e6, 2).'M',
            $size >= 1e3 => number_format($amount / 1e3, 1).'K',
            default => number_format($amount),
        };
    }
}
