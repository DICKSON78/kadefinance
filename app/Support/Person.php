<?php

namespace App\Support;

use App\Models\PayrollEmployee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** How a person is shown: their name, picture and the ring that tells a man from a woman, the same on every page. */
class Person
{
    /** A member of a group is shown as the client behind them. */
    public static function behind(?Model $record): ?Model
    {
        return $record !== null && $record->getAttribute('gender') === null && $record->isRelation('client') ? ($record->client ?? $record) : $record;
    }

    public static function name(?Model $person): string
    {
        return (string) ($person?->full_name ?: $person?->name);
    }

    public static function photo(?Model $person): ?string
    {
        return $person !== null && method_exists($person, 'photoUrl') ? $person->photoUrl() : null;
    }

    public static function ring(?Model $person): string
    {
        return match (strtolower((string) ($person?->getAttribute('gender') ?? self::staffFile($person)?->gender))) {
            'male' => 'is-male', 'female' => 'is-female', default => '',
        };
    }

    /** The letter in place of a picture; a title before the name does not count. */
    public static function letter(string $name): string
    {
        return mb_strtoupper(mb_substr(preg_replace('/^((dr|mr|mrs|ms|miss|prof|eng|adv|rev|hon|capt)\b\.?\s+)+/i', '', $name) ?: $name, 0, 1));
    }

    /** The same name has the same colour on every page; partials/table-marks counts the same way. */
    public static function tone(string $name): int
    {
        return collect(mb_str_split(mb_strtolower($name)))->reduce(fn (int $sum, string $letter, int $place) => $sum + mb_ord($letter) * ($place + 1), 0) % 8;
    }

    /** The number they are known by in the office, or else their phone. */
    public static function number(?Model $person): ?string
    {
        return $person?->getAttribute('client_no') ?? $person?->getAttribute('emp_no') ?? $person?->getAttribute('customer_no') ?? self::staffFile($person)?->emp_no ?? $person?->getAttribute('phone');
    }

    /** Somebody who signs in has their gender and number on the staff file, when they have one. Read once for a whole page. */
    private static function staffFile(?Model $person): ?PayrollEmployee
    {
        return $person instanceof User
            ? once(fn () => PayrollEmployee::whereNotNull('user_id')->get(['id', 'user_id', 'gender', 'emp_no'])->keyBy('user_id'))->get($person->id)
            : null;
    }
}
