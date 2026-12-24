<?php

namespace App\Services;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Two-step sign-in: a code from an authenticator app after the password. */
class TwoFactor
{
    /** Give the user a secret to put in the app. It counts only once a code is confirmed. */
    public function start(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => Totp::secret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    /** @return list<string>|null Recovery codes to show once, or null when the code is wrong. */
    public function confirm(User $user, string $code): ?array
    {
        $step = $user->two_factor_secret ? Totp::match($user->two_factor_secret, $this->digits($code)) : null;
        if ($step === null) {
            return null;
        }

        $codes = array_map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill([
            'two_factor_recovery_codes' => array_map($this->hash(...), $codes),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
        ])->save();

        return $codes;
    }

    /** Whether the code is right. Every code, from the app or a recovery one, works once. */
    public function accepts(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $user = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if (! $user->usesTwoFactor()) {
                return false;
            }

            $step = Totp::match($user->two_factor_secret, $this->digits($code), (int) $user->two_factor_last_step);
            if ($step !== null) {
                return $user->forceFill(['two_factor_last_step' => $step])->save();
            }

            $left = $user->two_factor_recovery_codes ?? [];
            $used = array_search($this->hash(Str::lower(trim($code))), $left, true);
            if ($used === false) {
                return false;
            }
            unset($left[$used]);

            return $user->forceFill(['two_factor_recovery_codes' => array_values($left)])->save();
        });
    }

    public function turnOff(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();
    }

    private function digits(string $code): string
    {
        return preg_replace('/\D/', '', $code);
    }

    private function hash(string $code): string
    {
        return hash('sha256', $code);
    }
}
