<?php

namespace App\Support;

/** The minutes of a meeting as HTML: made safe, a line under the other, with what a line is about in bold. */
class MinuteText
{
    /** What a line may begin with, in the languages of the pages. The room of a meeting marks the same words. */
    public const MARKS = ['point' => ['Point', 'Hoja'], 'decision' => ['Decision', 'Azimio'], 'note' => ['Note', 'Kumbuka']];

    public static function html(?string $text): string
    {
        $words = implode('|', array_merge(...array_values(self::MARKS)));

        return nl2br((string) preg_replace('/^('.$words.'):/mu', '<b>$1:</b>', e((string) $text)));
    }
}
