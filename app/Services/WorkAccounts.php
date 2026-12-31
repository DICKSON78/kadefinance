<?php

namespace App\Services;

use App\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Sign-in with an account the person already has at Google or Microsoft (OpenID Connect, code flow with PKCE).
 * A person is known only by the id the provider gives. The email is not used to find them: at Microsoft whoever runs
 * an organisation can write any email on an account. So an account is connected once, from the profile, with the password.
 */
class WorkAccounts
{
    public const PROVIDERS = [
        'google' => ['name' => 'Google', 'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token'],
        'microsoft' => ['name' => 'Microsoft', 'authorize' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/authorize', 'token' => 'https://login.microsoftonline.com/organizations/oauth2/v2.0/token'],
    ];

    /** Session key of a visit to the provider that has not come back yet. */
    private const TRIP = 'work_account.trip';

    /** @return array<string, string> Provider => name, of those the platform has keys for. */
    public static function open(): array
    {
        $keys = SystemSetting::whereIn('setting_key', ['google_client_id', 'google_client_secret', 'microsoft_client_id', 'microsoft_client_secret'])->get()->pluck('setting_value', 'setting_key');

        return array_filter(array_map(fn (array $about): string => $about['name'], self::PROVIDERS), fn (string $provider): bool => filled($keys["{$provider}_client_id"] ?? null) && filled($keys["{$provider}_client_secret"] ?? null), ARRAY_FILTER_USE_KEY);
    }

    /** Where the person goes to sign in. Nobody else can finish the visit that starts here. */
    public function start(Request $request, string $provider, ?int $connectTo = null): string
    {
        $trip = ['provider' => $provider, 'state' => Str::random(40), 'nonce' => Str::random(40), 'verifier' => Str::random(64), 'connect' => $connectTo, 'until' => now()->addMinutes(10)->timestamp];
        $request->session()->put(self::TRIP, $trip);

        return self::PROVIDERS[$provider]['authorize'].'?'.http_build_query([
            'client_id' => SystemSetting::getValue("{$provider}_client_id"), 'redirect_uri' => route('login.with.back', $provider), 'response_type' => 'code', 'scope' => 'openid email',
            'state' => $trip['state'], 'nonce' => $trip['nonce'], 'code_challenge' => $this->encode(hash('sha256', $trip['verifier'], true)), 'code_challenge_method' => 'S256', 'prompt' => 'select_account',
        ]);
    }

    /**
     * @return array{subject: string, email: ?string, connect: ?int}
     *
     * @throws \DomainException
     */
    public function finish(Request $request, string $provider): array
    {
        // Used once, right or wrong.
        $trip = $request->session()->pull(self::TRIP);
        if (! $trip || $trip['provider'] !== $provider || $trip['until'] < now()->timestamp || ! hash_equals($trip['state'], (string) $request->string('state'))) {
            throw new \DomainException('That took too long or was started somewhere else. Try again.');
        }
        $name = self::PROVIDERS[$provider]['name'];
        if ($request->filled('error') || $request->string('code')->isEmpty()) {
            throw new \DomainException("You did not finish signing in at {$name}.");
        }

        $clientId = (string) SystemSetting::getValue("{$provider}_client_id");
        $answer = rescue(fn () => Http::asForm()->acceptJson()->connectTimeout(5)->timeout(10)->post(self::PROVIDERS[$provider]['token'], [
            'grant_type' => 'authorization_code', 'code' => (string) $request->string('code'), 'redirect_uri' => route('login.with.back', $provider),
            'client_id' => $clientId, 'client_secret' => SystemSetting::getValue("{$provider}_client_secret"), 'code_verifier' => $trip['verifier'],
        ]));
        if (! $answer?->successful()) {
            // The keys are wrong or have ended; whoever runs the platform has to see it.
            logger()->warning("Sign-in with {$name} failed.", ['status' => $answer?->status(), 'error' => $answer?->json('error')]);
            throw new \DomainException("{$name} did not confirm the account. Try again, or use your password.");
        }

        $claims = $this->claims((string) $answer->json('id_token'));
        if (! $this->fits($claims, $provider, $clientId, $trip['nonce'])) {
            logger()->warning("Sign-in with {$name} gave an answer that is not for us.");
            throw new \DomainException("{$name} did not confirm the account. Try again, or use your password.");
        }

        return ['subject' => $claims['sub'], 'email' => isset($claims['email']) ? Str::limit((string) $claims['email'], 250, '') : null, 'connect' => $trip['connect']];
    }

    /**
     * What the token says. It came straight from the provider over TLS, so its signature need not be checked (OpenID Connect Core 3.1.3.7).
     *
     * @return array<string, mixed>
     */
    private function claims(string $token): array
    {
        $claims = json_decode((string) base64_decode(strtr(explode('.', $token)[1] ?? '', '-_', '+/')), true);

        return is_array($claims) ? $claims : [];
    }

    /** @param  array<string, mixed>  $claims */
    private function fits(array $claims, string $provider, string $clientId, string $nonce): bool
    {
        $issuers = $provider === 'google' ? ['https://accounts.google.com', 'accounts.google.com'] : ['https://login.microsoftonline.com/'.($claims['tid'] ?? '').'/v2.0'];

        return in_array($claims['iss'] ?? null, $issuers, true)
            && ($claims['aud'] ?? null) === $clientId
            && is_numeric($claims['exp'] ?? null) && $claims['exp'] > now()->subMinute()->timestamp
            && is_string($claims['nonce'] ?? null) && hash_equals($nonce, $claims['nonce'])
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== '' && strlen($claims['sub']) <= 255;
    }

    private function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
