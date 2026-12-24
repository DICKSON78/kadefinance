<?php

namespace App\Support;

/** Time-based one-time codes as authenticator apps make them (RFC 6238: SHA-1, 6 digits, 30 seconds). */
class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    private const PERIOD = 30;

    /** A new secret of 160 bits, in the base32 form that authenticator apps accept. */
    public static function secret(): string
    {
        return implode('', array_map(fn () => self::ALPHABET[random_int(0, 31)], range(1, 32)));
    }

    public static function step(): int
    {
        return intdiv(now()->timestamp, self::PERIOD);
    }

    public static function code(string $secret, int $step): string
    {
        $hash = hash_hmac('sha1', pack('J', $step), self::decode($secret), true);
        $offset = ord($hash[19]) & 0xF;
        $number = unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF;

        return str_pad((string) ($number % 1_000_000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * The time step a code belongs to, or null when it is wrong. One step either
     * side is allowed for a slow clock; steps up to $after were already used.
     */
    public static function match(string $secret, string $code, int $after = 0): ?int
    {
        foreach ([0, -1, 1] as $drift) {
            $step = self::step() + $drift;
            if ($step > $after && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    /** Address that opens an authenticator app with the account filled in. */
    public static function uri(string $secret, string $account): string
    {
        $issuer = config('app.name');

        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query(['secret' => $secret, 'issuer' => $issuer]);
    }

    private static function decode(string $secret): string
    {
        $bits = '';
        foreach (str_split($secret) as $letter) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $letter)), 5, '0', STR_PAD_LEFT);
        }

        return implode('', array_map(fn (string $byte) => chr(bindec($byte)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
    }
}
