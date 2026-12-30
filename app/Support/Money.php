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

    /** A part of a whole in words, as under a figure on a card: "59% of all clients". */
    public static function share(float|int|string|null $part, float|int|string|null $whole, string $words): string
    {
        $percent = (float) $whole > 0 ? (float) $part / (float) $whole * 100 : 0;

        return ($percent > 0 && $percent < 1 ? 'Under 1' : number_format($percent)).'% '.$words;
    }
}
