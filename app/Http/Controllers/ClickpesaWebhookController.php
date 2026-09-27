<?php

namespace App\Http\Controllers;

use App\Models\ClickpesaTransaction;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Public Clickpesa webhook receiver.
 *
 * Clickpesa POSTs PAYMENT RECEIVED / PAYMENT FAILED events for USSD-PUSH
 * collections. The orderReference is matched to a pending clickpesa_transactions
 * row, then the repayment is recorded through RepaymentService (idempotent).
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

        if (! $transaction) {
            Log::warning('Clickpesa webhook unknown order reference', ['orderReference' => $orderReference]);

            return response()->json(['status' => 'ignored'], 200);
        }

        if (! $this->authorized($request, $transaction->institution_id)) {
            Log::warning('Clickpesa webhook signature mismatch', ['orderReference' => $orderReference]);

            return response()->json(['status' => 'forbidden'], 403);
        }

        // Idempotency: already settled, respond ok without re-processing.
        if ($transaction->status === 'Success') {
            return response()->json(['status' => 'ok', 'processed' => false]);
        }

        Tenant::set($transaction->institution_id);

        $webhookStatus = strtoupper((string) ($data['status'] ?? ($event === 'PAYMENT RECEIVED' ? 'SUCCESS' : 'PROCESSING')));

        $transaction->fill([
            'clickpesa_id' => $data['id'] ?? $transaction->clickpesa_id,
            'channel' => $data['channel'] ?? $transaction->channel,
            'message' => $data['message'] ?? $transaction->message,
            'payload' => $payload,
        ]);

        if (in_array($webhookStatus, ['SUCCESS', 'SETTLED'], true) || str_contains($event, 'PAYMENT RECEIVED')) {
            return $this->settle($transaction, $data);
        }

        if (in_array($webhookStatus, ['FAILED', 'EXPIRED', 'REVERSED'], true) || str_contains($event, 'PAYMENT FAILED')) {
            $transaction->status = 'Failed';
            $transaction->save();

            return response()->json(['status' => 'ok', 'processed' => false]);
        }

        // PROCESSING / PENDING: update state and await a final event.
        $transaction->status = 'Processing';
        $transaction->save();

        return response()->json(['status' => 'ok', 'processed' => false]);
    }

    protected function settle(ClickpesaTransaction $transaction, array $data): \Illuminate\Http\JsonResponse
    {
        $transaction->save();

        $loan = Loan::find($transaction->loan_id);
        $amount = $data['collectedAmount'] ?? $transaction->amount;

        if ($loan && in_array($loan->status, ['Disbursed', 'Active'], true)) {
            try {
                app(RepaymentService::class)->record(
                    $loan,
                    (float) $amount,
                    today(),
                    'Clickpesa',
                    'Via Clickpesa ' . $transaction->order_reference,
                    null,
                    ['username' => 'clickpesa']
                );

                $transaction->status = 'Success';
                $transaction->paid_at = now();
                $transaction->save();

                return response()->json(['status' => 'ok', 'processed' => true]);
            } catch (\Throwable $e) {
                Log::error('Clickpesa repayment recording failed', ['transaction' => $transaction->id, 'error' => $e->getMessage()]);

                return response()->json(['status' => 'error'], 500);
            }
        }

        $transaction->status = 'Success';
        $transaction->paid_at = now();
        $transaction->save();

        return response()->json(['status' => 'ok', 'processed' => false]);
    }

    /**
     * Optional shared-secret check when a webhook secret is configured
     * (per institution, else platform CLICKPESA_WEBHOOK_SECRET).
     */
    protected function authorized(Request $request, ?int $institutionId): bool
    {
        $secret = $institutionId
            ? (InstitutionSetting::getValue($institutionId, 'clickpesa_webhook_secret') ?: config('clickpesa.webhook_secret'))
            : config('clickpesa.webhook_secret');

        if (! $secret) {
            return true;
        }

        $provided = $request->header('X-Clickpesa-Secret') ?: $request->input('secret');

        return hash_equals((string) $secret, (string) $provided);
    }
}