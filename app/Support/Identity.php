<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Guarantor;
use Closure;
use Illuminate\Database\Eloquent\Builder;

/** Whether two records are about one person: the same ID number, or the same phone. */
class Identity
{
    /** @return list<string|Closure> Digits with a plus, spaces or dashes; at least nine digits. */
    public static function phoneRules(): array
    {
        return ['string', 'max:20', 'regex:/^\+?[\d\s()\-]+$/', 'regex:/(\d\D*){9}/'];
    }

    public static function phone(?string $phone): string
    {
        return substr((string) preg_replace('/\D/', '', (string) $phone), -9);
    }

    public static function number(?string $number): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) $number));
    }

    /** The other client who already has this ID number. */
    public static function clientWithNumber(?string $number, ?int $exceptId = null): ?Client
    {
        $number = self::number($number);

        return $number === '' ? null : Client::when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(UPPER(id_number), '-', ''), ' ', ''), '/', ''), '.', '') = ?", [$number])->first();
    }

    /** Another client with this phone. A family may share one, so it is only pointed out. */
    public static function clientWithPhone(?string $phone, ?int $exceptId = null): ?Client
    {
        $phone = self::phone($phone);

        return strlen($phone) < 9 ? null : Client::when($exceptId, fn (Builder $query) => $query->whereKeyNot($exceptId))
            ->whereRaw("REPLACE(REPLACE(phone, ' ', ''), '-', '') LIKE ?", ['%'.$phone])->first();
    }

    /** Validation: an ID number belongs to one client of the institution. */
    public static function oneClient(?int $exceptId = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($exceptId): void {
            if ($other = self::clientWithNumber((string) $value, $exceptId)) {
                $fail("This ID number belongs to {$other->full_name} ({$other->client_no}), who is already a client.");
            }
        };
    }

    /** @param  array{phone?: string|null, id_number?: string|null}|Guarantor  $person */
    public static function isSame(Client $client, array|Guarantor $person): bool
    {
        $number = self::number($person['id_number'] ?? null);

        return ($number !== '' && $number === self::number($client->id_number)) || (self::phone($person['phone'] ?? null) !== '' && self::phone($person['phone'] ?? null) === self::phone($client->phone));
    }
}
