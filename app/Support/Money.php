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

    private const ONES = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];

    private const TENS = [2 => 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];

    /** An amount as a contract writes it: "Three million five hundred thousand shillings only". */
    public static function words(float|int|string|null $amount): string
    {
        $cents = (int) round(abs((float) $amount) * 100);
        $whole = intdiv($cents, 100);
        $cents %= 100;

        return ucfirst(($whole === 0 ? 'zero' : self::spell($whole)).' '.($whole === 1 ? 'shilling' : 'shillings').($cents ? ' and '.self::spell($cents).($cents === 1 ? ' cent' : ' cents') : '').' only');
    }

    private static function spell(int $number): string
    {
        foreach ([1_000_000_000_000 => 'trillion', 1_000_000_000 => 'billion', 1_000_000 => 'million', 1000 => 'thousand', 100 => 'hundred'] as $size => $name) {
            if ($number >= $size) {
                $rest = $number % $size;

                return self::spell(intdiv($number, $size))." {$name}".($rest ? ($rest < 100 ? ' and ' : ' ').self::spell($rest) : '');
            }
        }

        return $number < 20 ? self::ONES[$number] : self::TENS[intdiv($number, 10)].($number % 10 ? '-'.self::ONES[$number % 10] : '');
    }
}
