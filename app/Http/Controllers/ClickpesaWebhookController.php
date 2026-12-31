<?php

namespace App\Http\Controllers;

use App\Models\ClickpesaTransaction;
use App\Models\GatewayPayout;
use App\Services\ClickpesaService;
use App\Services\GatewayPayments;
use App\Services\GatewayPayouts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Public Clickpesa webhook receiver.
 *
 * Clickpesa POSTs PAYMENT RECEIVED / PAYMENT FAILED events for USSD-PUSH
 * collections. The orderReference is matched to a pending clickpesa_transactions
 * row, then GatewayPayments records the money (safe to repeat).
 */
class ClickpesaWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $payload = $request->json()->all();
        $event = strtoupper((string) ($payload['event'] ?? ''));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $orderReference = (string) ($data['orderReference'] ?? ($data['order_reference'] ?? ''));

        if ($orderReference === '') {
            Log::warning('Clickpesa webhook missing orderReference', ['event' => $event]);

            return response()->json(['status' => 'ignored'], 200);
        }

        $transaction = ClickpesaTransaction::withoutGlobalScopes()
            ->where('order_reference', $orderReference)
            ->first();

        // Money we sent. What the message says is not believed: the gateway is asked.
        if (! $transaction && $payout = GatewayPayout::withoutGlobalScopes()->where('order_reference', $orderReference)->first()) {
            app(GatewayPayouts::class)->ask($payout);

            return response()->json(['status' => 'ok']);
        }

        if (! $transaction) {
            Log::warning('Clickpesa webhook unknown order reference', ['orderReference' => $orderReference]);

            return response()->json(['status' => 'ignored'], 200);
        }

        $payments = app(GatewayPayments::class);

        // Nothing proves who sent an unsigned message, and an invoice is the platform's own
        // money: for both, only what the gateway itself reports is trusted.
        if ($transaction->billing_invoice_id || ! $this->webhookSecret($transaction->institution_id)) {
            $result = $payments->confirm($transaction);

            if ($result === null) {
                return response()->json(['status' => 'unverified'], 503);
            }
        } else {
            if (! $this->authorized($request, $transaction->institution_id)) {
                Log::warning('Clickpesa webhook signature mismatch', ['orderReference' => $orderReference]);

                return response()->json(['status' => 'forbidden'], 403);
            }

            $result = $payments->apply($transaction, ['status' => $this->status($event, $data)] + $data);
        }

        return isset($result['error'])
            ? response()->json(['status' => 'error'], 500)
            : response()->json(['status' => 'ok', 'processed' => $result['processed']]);
    }

    /** @param  array<string, mixed>  $data */
    private function status(string $event, array $data): string
    {
        return match (true) {
            str_contains($event, 'PAYMENT RECEIVED') => 'SUCCESS',
            str_contains($event, 'PAYMENT FAILED') => 'FAILED',
            default => (string) ($data['status'] ?? 'PROCESSING'),
        };
    }

    private function webhookSecret(?int $institutionId): ?string
    {
        return app(ClickpesaService::class)->config((int) $institutionId)['webhook_secret'];
    }

    private function authorized(Request $request, ?int $institutionId): bool
    {
        $provided = $request->header('X-Clickpesa-Secret') ?: $request->input('secret');

        return hash_equals((string) $this->webhookSecret($institutionId), (string) $provided);
    }
}
