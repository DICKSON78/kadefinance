<?php

namespace App\Services;

use App\Models\InstitutionSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Clickpesa payment gateway client (USSD-PUSH mobile money collection).
 *
 * Credentials are resolved per institution from the institution_settings table
 * (clickpesa_enabled, clickpesa_client_id, clickpesa_api_key, clickpesa_webhook_secret)
 * with fallback to the CLICKPESA_* environment variables for the platform itself.
 *
 * API reference: https://docs.clickpesa.com
 * Base URL: https://api.clickpesa.com/third-parties
 */
class ClickpesaService
{
    public const API_BASE = 'https://api.clickpesa.com/third-parties';

    public function isConfigured(int $institutionId): bool
    {
        $config = $this->config($institutionId);

        return $config['enabled']
            && $config['client_id'] !== null
            && $config['api_key'] !== null;
    }

    /**
     * Resolve per-institution (or platform fallback) gateway credentials.
     *
     * @return array{enabled: bool, client_id: ?string, api_key: ?string, webhook_secret: ?string}
     */
    public function config(int $institutionId): array
    {
        $enabledSetting = InstitutionSetting::getValue($institutionId, 'clickpesa_enabled');

        return [
            'enabled' => $enabledSetting !== null
                ? (bool) $enabledSetting
                : (bool) config('clickpesa.enabled', false),
            'client_id' => InstitutionSetting::getValue($institutionId, 'clickpesa_client_id')
                ?: config('clickpesa.client_id'),
            'api_key' => InstitutionSetting::getValue($institutionId, 'clickpesa_api_key')
                ?: config('clickpesa.api_key'),
            'webhook_secret' => InstitutionSetting::getValue($institutionId, 'clickpesa_webhook_secret')
                ?: config('clickpesa.webhook_secret'),
        ];
    }

    /** JWT access token (valid 1 hour); cached per institution for 55 minutes. */
    public function token(int $institutionId, ?string $clientId = null, ?string $apiKey = null): string
    {
        $config = $this->config($institutionId);
        $clientId = $clientId ?? $config['client_id'];
        $apiKey = $apiKey ?? $config['api_key'];

        if (! $clientId || ! $apiKey) {
            throw new \RuntimeException('Clickpesa gateway is not configured (missing client id or api key).');
        }

        $cacheKey = 'clickpesa.token.' . $institutionId;

        return Cache::remember($cacheKey, now()->addMinutes(55), function () use ($clientId, $apiKey) {
            $response = Http::timeout(15)
                ->withHeaders(['client-id' => $clientId, 'api-key' => $apiKey])
                ->post(self::API_BASE . '/generate-token')
                ->throw();

            $data = $response->json();

            if (! ($data['success'] ?? false) || empty($data['token'])) {
                throw new \RuntimeException('Clickpesa token generation failed: ' . ($data['message'] ?? 'unknown error'));
            }

            $token = $data['token'];

            return Str::startsWith($token, 'Bearer ') ? $token : 'Bearer ' . $token;
        });
    }

    /**
     * Send a USSD-PUSH request to the customer's mobile money wallet.
     *
     * @param  array{amount: string, currency: string, orderReference: string, phoneNumber: string}  $payload
     */
    public function initiateUssdPush(int $institutionId, array $payload): array
    {
        $response = Http::timeout(20)
            ->withHeaders(['Authorization' => $this->token($institutionId)])
            ->post(self::API_BASE . '/payments/initiate-ussd-push-request', $payload)
            ->throw();

        return $response->json();
    }

    /** Query a payment's current status by order reference. */
    public function queryPayment(int $institutionId, string $orderReference): array
    {
        $response = Http::timeout(15)
            ->withHeaders(['Authorization' => $this->token($institutionId)])
            ->get(self::API_BASE . '/payments/' . rawurlencode($orderReference))
            ->throw();

        $body = $response->json();

        return is_array($body) && array_key_exists(0, $body) ? $body[0] : (array) $body;
    }

    /** Normalize a phone number to Clickpesa format: country code, no plus sign (e.g. 255712345678). */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = ltrim(preg_replace('/[^0-9]/', '', (string) $phone), '0');

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 9) {
            $digits = '255' . $digits;
        }

        return $digits;
    }
}