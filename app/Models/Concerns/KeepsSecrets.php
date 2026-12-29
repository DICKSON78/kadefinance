<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Crypt;

/** Passwords and keys among the settings are encrypted in the database. Those saved before are read as they are. */
trait KeepsSecrets
{
    private const SEALED = 'sealed:';

    protected function settingValue(): Attribute
    {
        return Attribute::get(fn (?string $value) => $value !== null && str_starts_with($value, self::SEALED) ? rescue(fn () => Crypt::decryptString(substr($value, strlen(self::SEALED)))) : $value);
    }

    private static function sealed(string $key, mixed $value): mixed
    {
        return filled($value) && preg_match('/(password|secret|api_key)$/', $key) ? self::SEALED.Crypt::encryptString((string) $value) : $value;
    }
}
