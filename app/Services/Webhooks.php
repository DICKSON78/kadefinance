<?php

namespace App\Services;

use App\Models\Loan;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\ApiShape;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Tells other systems what happened here. The message is written in the same transaction as the work
 * (an outbox, as in Apache Fineract), so nothing is told that did not happen and nothing that happened is forgotten.
 */
class Webhooks
{
    public const EVENTS = [
        'client.created' => 'A borrower is added',
        'loan.approved' => 'A loan is approved',
        'loan.rejected' => 'A loan is refused',
        'loan.disbursed' => 'A loan is paid out',
        'loan.disbursement_reversed' => 'A payout is taken back',
        'loan.repaid' => 'A payment is received',
        'loan.payment_reversed' => 'A payment is reversed',
        'loan.paused' => 'Payments are paused',
        'loan.restructured' => 'A loan is restructured',
        'loan.written_off' => 'A loan is written off',
        'loan.write_off_reversed' => 'A write-off is taken back',
        'loan.recovered' => 'Money comes in on a written-off loan',
    ];

    /** Minutes to wait after each try that failed. After the last one we stop. */
    private const WAITS = [1, 5, 30, 120, 720, 1440];

    /** @param  array<string, mixed>  $more */
    public function loan(string $event, Loan $loan, array $more = []): void
    {
        app(Campaigns::class)->happened($event, $loan->client, $loan->fresh(['schedules', 'loanOfficer']) ?? $loan, isset($more['payment']['amount']) ? (float) $more['payment']['amount'] : null);
        $this->tell((int) $loan->institution_id, $event, fn (): array => ['loan' => ApiShape::loan($loan->fresh(['client', 'product']) ?? $loan)] + $more);
    }

    /** @param  callable(): array<string, mixed>  $data  Worked out only when somebody listens. */
    public function tell(int $institutionId, string $event, callable $data): void
    {
        $listening = WebhookEndpoint::withoutGlobalScopes()->where('institution_id', $institutionId)->where('is_active', true)->get()
            ->filter(fn (WebhookEndpoint $endpoint) => in_array($event, $endpoint->events, true));
        if ($listening->isEmpty()) {
            return;
        }

        $id = (string) Str::uuid();
        $payload = ['id' => $id, 'event' => $event, 'happened_at' => now()->toIso8601String(), 'data' => $data()];
        foreach ($listening as $endpoint) {
            WebhookDelivery::create(['institution_id' => $institutionId, 'webhook_endpoint_id' => $endpoint->id, 'event_id' => $id, 'event' => $event, 'payload' => $payload, 'next_try_at' => now()]);
        }
    }

    /** @return int How many messages arrived. */
    public function send(): int
    {
        return WebhookDelivery::withoutGlobalScopes()->where('status', 'Waiting')->where('next_try_at', '<=', now())
            ->with(['endpoint' => fn ($query) => $query->withoutGlobalScopes()])->oldest('id')->limit(200)->get()
            ->filter(fn (WebhookDelivery $delivery) => $this->deliver($delivery))->count();
    }

    public function deliver(WebhookDelivery $delivery): bool
    {
        $endpoint = $delivery->endpoint;
        $body = json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $time = now()->timestamp;
        $code = null;
        $problem = null;

        try {
            $address = $this->publicAddress($endpoint->url);
            if (! $endpoint->is_active) {
                $problem = 'The address is switched off.';
            } elseif ($address === null) {
                $problem = 'The address must be https and open to the internet.';
            } else {
                [$host, $port, $ip] = $address;
                $response = Http::timeout(10)->connectTimeout(5)->withoutRedirecting()
                    // Sent to the address that was just checked, whatever the name says a moment later.
                    ->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]])
                    ->withHeaders(['X-FedhaDesk-Event' => $delivery->event, 'X-FedhaDesk-Signature' => "t={$time},v1=".hash_hmac('sha256', "{$time}.{$body}", $endpoint->secret), 'User-Agent' => 'FedhaDesk'])
                    ->withBody($body, 'application/json')->post($endpoint->url);
                $code = $response->status();
                $problem = $response->successful() ? null : "The other system answered {$code}.";
            }
        } catch (ConnectionException) {
            $problem = 'The other system could not be reached.';
        }

        $attempts = $delivery->attempts + 1;
        $wait = self::WAITS[$attempts - 1] ?? null;
        $delivery->update([
            'attempts' => $attempts, 'response_code' => $code, 'problem' => $problem, 'sent_at' => $problem === null ? now() : null,
            'status' => $problem === null ? 'Sent' : ($wait === null ? 'Failed' : 'Waiting'), 'next_try_at' => $problem !== null && $wait !== null ? now()->addMinutes($wait) : null,
        ]);

        return $problem === null;
    }

    /**
     * Where the address leads, or null when it is not https or leads into a private network,
     * so that nobody can use this server to reach machines behind it.
     *
     * @return array{0: string, 1: int, 2: string}|null
     */
    public function publicAddress(string $url): ?array
    {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '';
        if (($parts['scheme'] ?? '') !== 'https' || $host === '' || isset($parts['user'])) {
            return null;
        }
        $found = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        foreach ($found as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
                return null;
            }
        }

        return $found === [] ? null : [$host, $parts['port'] ?? 443, $found[0]];
    }
}
