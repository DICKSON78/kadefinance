<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Institution;
use App\Models\Insurance\Customer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;

/** Signs a client, or the customer of an insurance company, in with a code sent to the phone on their file. Never says whether a phone is on file. */
class ClientSignIn
{
    private const WAITING = 'client_page_code';

    private const MINUTES = 10;

    private const TRIES = 5;

    private const CODES_PER_DAY = 8;

    public function __construct(private readonly SmsService $sms) {}

    /** @return bool False when this phone asked for too many codes. */
    public function send(Institution $institution, string $phone): bool
    {
        $digits = substr((string) preg_replace('/\D/', '', $phone), -9);
        $day = "client-code:{$institution->id}:{$digits}";
        if (RateLimiter::tooManyAttempts($day, self::CODES_PER_DAY) || RateLimiter::tooManyAttempts($day.':soon', 2)) {
            return false;
        }
        RateLimiter::hit($day, 86400);
        RateLimiter::hit($day.':soon', 120);

        $people = $institution->isInsurer() ? Customer::withPhone($phone) : Client::withPhone($phone);
        $code = (string) random_int(100000, 999999);
        session()->put(self::WAITING, ['institution' => $institution->id, 'code' => $this->seal($code), 'clients' => $people->modelKeys(), 'until' => now()->addMinutes(self::MINUTES)->timestamp, 'tries' => 0]);
        if ($people->isNotEmpty()) {
            $text = __('Your code for :name is :code. It works for :minutes minutes. Give it to nobody.', ['name' => $institution->name, 'code' => $code, 'minutes' => self::MINUTES]);
            // After the answer, so that its speed does not tell whether the phone is on file.
            defer(fn () => $this->sms->send($people->first()->phone, $text, $institution->id, $people->first(), 'Sign-in code for the client page'));
        }

        return true;
    }

    public function isWaiting(Institution $institution): bool
    {
        $waiting = session(self::WAITING);

        return $waiting && $waiting['institution'] === $institution->id && $waiting['until'] > now()->timestamp;
    }

    /** @return Collection<int, Client|Customer>|null The people with that phone, or null when the code is wrong or too old. */
    public function check(Institution $institution, string $code): ?Collection
    {
        if (! $this->isWaiting($institution)) {
            return null;
        }
        $waiting = session(self::WAITING);
        if ($waiting['tries'] >= self::TRIES) {
            session()->forget(self::WAITING);

            return null;
        }
        if ($waiting['clients'] === [] || ! hash_equals($waiting['code'], $this->seal($code))) {
            session()->put(self::WAITING.'.tries', $waiting['tries'] + 1);

            return null;
        }
        session()->forget(self::WAITING);

        return self::people($institution, $waiting['clients']);
    }

    /**
     * @param  list<int>  $keys
     * @return Collection<int, Client|Customer>
     */
    public static function people(Institution $institution, array $keys): Collection
    {
        return $institution->isInsurer() ? Customer::whereKey($keys)->get() : Client::whereKey($keys)->where('is_active', true)->get();
    }

    private function seal(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
