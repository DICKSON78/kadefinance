<?php

namespace App\Services;

use App\Models\InstitutionSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Clickpesa payment gateway client (USSD-PUSH mobile money collection).
 *
 * Each institution has its own credentials in the institution_settings table
 * (clickpesa_enabled, clickpesa_client_id, clickpesa_api_key, clickpesa_webhook_secret).
 * The CLICKPESA_* environment variables are the platform's own account, for its invoices.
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
     * Gateway credentials of an institution, or of the platform itself for id 0.
     * An institution never borrows the platform's: its clients' repayments would
     * then land in the platform's account.
     *
     * @return array{enabled: bool, client_id: ?string, api_key: ?string, webhook_secret: ?string, checksum_key: ?string}
     */
    public function config(int $institutionId): array
    {
        $value = fn (string $key) => $institutionId === GatewayPayments::PLATFORM
            ? config('clickpesa.'.$key)
            : InstitutionSetting::getValue($institutionId, 'clickpesa_'.$key);

        return [
            'enabled' => (bool) $value('enabled'),
            'client_id' => $value('client_id') ?: null,
            'api_key' => $value('api_key') ?: null,
            'webhook_secret' => $value('webhook_secret') ?: null,
            'checksum_key' => $value('checksum_key') ?: null,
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

        // Changed credentials must not keep using the old account's token.
        $cacheKey = 'clickpesa.token.'.$institutionId.'.'.hash('sha256', $clientId.'|'.$apiKey);

        return Cache::remember($cacheKey, now()->addMinutes(55), function () use ($clientId, $apiKey) {
            $response = Http::timeout(15)
                ->withHeaders(['client-id' => $clientId, 'api-key' => $apiKey])
                ->post(self::API_BASE.'/generate-token')
                ->throw();

            $data = $response->json();

            if (! ($data['success'] ?? false) || empty($data['token'])) {
                throw new \RuntimeException('Clickpesa token generation failed: '.($data['message'] ?? 'unknown error'));
            }

            $token = $data['token'];

            return Str::startsWith($token, 'Bearer ') ? $token : 'Bearer '.$token;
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
            ->post(self::API_BASE.'/payments/initiate-ussd-push-request', $payload)
            ->throw();

        return $response->json();
    }

    /** Query a payment's current status by order reference. */
    public function queryPayment(int $institutionId, string $orderReference): array
    {
        $response = Http::timeout(15)
            ->withHeaders(['Authorization' => $this->token($institutionId)])
            ->get(self::API_BASE.'/payments/'.rawurlencode($orderReference))
            ->throw();

        $body = $response->json();

        return is_array($body) && array_key_exists(0, $body) ? $body[0] : (array) $body;
    }

    /**
     * What a payout would cost and whose account it is. Nothing is sent.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function previewPayout(int $institutionId, string $method, array $order): array
    {
        return $this->payout($institutionId, $method === 'Bank' ? 'preview-bank-payout' : 'preview-mobile-money-payout', $order);
    }

    /**
     * Sends money from the account of the institution. The order reference makes it one order, however often it is sent.
     *
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    public function createPayout(int $institutionId, string $method, array $order): array
    {
        return $this->payout($institutionId, $method === 'Bank' ? 'create-bank-payout' : 'create-mobile-money-payout', $order);
    }

    /** @return array<string, mixed> */
    public function queryPayout(int $institutionId, string $orderReference): array
    {
        $body = Http::timeout(15)->withHeaders(['Authorization' => $this->token($institutionId)])->get(self::API_BASE.'/payouts/'.rawurlencode($orderReference))->throw()->json();

        return is_array($body) && array_key_exists(0, $body) ? (array) $body[0] : (array) $body;
    }

    /** @return list<array{name: string, bic: string}> Banks a payout can reach. */
    public function banks(int $institutionId): array
    {
        return (array) Http::timeout(15)->withHeaders(['Authorization' => $this->token($institutionId)])->get(self::API_BASE.'/list/banks')->throw()->json();
    }

    /**
     * @param  array<string, mixed>  $order
     * @return array<string, mixed>
     */
    private function payout(int $institutionId, string $path, array $order): array
    {
        $key = $this->config($institutionId)['checksum_key'];

        return (array) Http::timeout(30)->withHeaders(['Authorization' => $this->token($institutionId)])->post(self::API_BASE.'/payouts/'.$path, $key ? $order + ['checksum' => self::checksum($order, $key)] : $order)->throw()->json();
    }

    /** @param  array<string, mixed>  $order */
    public static function checksum(array $order, string $key): string
    {
        $sorted = function (array $values) use (&$sorted): array {
            if (! array_is_list($values)) {
                ksort($values);
            }

            return array_map(fn ($value) => is_array($value) ? $sorted($value) : $value, $values);
        };
        unset($order['checksum'], $order['checksumMethod']);

        return hash_hmac('sha256', (string) json_encode($sorted($order), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $key);
    }

    /** Normalize a phone number to Clickpesa format: country code, no plus sign (e.g. 255712345678). */
    public static function normalizePhone(?string $phone): ?string
    {
        $digits = ltrim(preg_replace('/[^0-9]/', '', (string) $phone), '0');

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) === 9) {
            $digits = '255'.$digits;
        }

        return $digits;
    }
}
