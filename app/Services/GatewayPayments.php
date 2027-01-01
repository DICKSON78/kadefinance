<?php

namespace App\Services;

use App\Models\BillingInvoice;
use App\Models\ClickpesaTransaction;
use App\Models\Loan;
use App\Models\VicobaLoan;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Mobile money requests and what happens once they are paid: a loan repayment is
 * recorded, or an invoice of the platform is settled. Loan money goes to the
 * institution's own gateway account, invoice money to the platform's.
 */
class GatewayPayments
{
    /** Gateway account of the platform itself, taken from the CLICKPESA_* environment values. */
    public const PLATFORM = 0;

    private const PAID = ['SUCCESS', 'SETTLED'];

    private const FAILED = ['FAILED', 'EXPIRED', 'REVERSED'];

    /** Minutes a customer has to answer the prompt before another one may be sent. */
    private const WAIT = 3;

    public function __construct(private ClickpesaService $gateway) {}

    /**
     * Ask the borrower's phone to pay a loan. The money goes to the institution's own gateway account.
     *
     * @return array{transaction: ClickpesaTransaction, processed: bool}
     *
     * @throws \DomainException when nothing could be asked
     */
    public function requestLoan(Loan $loan, float $amount, ?int $userId): array
    {
        return $this->ask($loan, 'loan_id', $amount, $userId);
    }

    /**
     * Ask the phone of a group member to pay their loan. The money lands with the institution, which holds it for the group.
     *
     * @return array{transaction: ClickpesaTransaction, processed: bool}
     *
     * @throws \DomainException when nothing could be asked
     */
    public function requestVicobaLoan(VicobaLoan $loan, float $amount, ?int $userId): array
    {
        return $this->ask($loan, 'vicoba_loan_id', $amount, $userId);
    }

    /** @return array{transaction: ClickpesaTransaction, processed: bool} */
    private function ask(Loan|VicobaLoan $loan, string $column, float $amount, ?int $userId): array
    {
        if (! $this->gateway->isConfigured($loan->institution_id)) {
            throw new \DomainException('Clickpesa mobile payment gateway is not configured for this institution.');
        }
        $phone = ClickpesaService::normalizePhone($loan->client?->phone);
        if (! $phone) {
            throw new \DomainException('This client has no valid phone number for a mobile money request.');
        }
        $open = $this->unfinished()->where($column, $loan->id)->latest('id')->first();
        if ($open && ! $this->hasEnded($open)) {
            throw new \DomainException('A payment request is already waiting on '.$open->phone.'. Try again in a few minutes.');
        }

        try {
            $transaction = ClickpesaTransaction::create([
                'institution_id' => $loan->institution_id, $column => $loan->id, 'client_id' => $loan->client_id, 'order_reference' => $this->loanReference($loan),
                'amount' => $amount, 'currency' => 'TZS', 'phone' => $phone, 'status' => 'Pending', 'initiated_by' => $userId,
            ]);
            $result = $this->gateway->initiateUssdPush($loan->institution_id, ['amount' => (string) $amount, 'currency' => 'TZS', 'orderReference' => $transaction->order_reference, 'phoneNumber' => $phone]);
            $recorded = $this->apply($transaction, $result);
        } catch (\Throwable $e) {
            Log::error('Clickpesa USSD push failed', ['loan' => $loan->loan_no, 'error' => $e->getMessage()]);

            throw new \DomainException('Mobile payment request failed: '.$e->getMessage(), previous: $e);
        }
        if ($transaction->refresh()->status === 'Failed') {
            throw new \DomainException('Mobile payment request failed: '.($result['message'] ?? 'Unknown error'));
        }

        return ['transaction' => $transaction, 'processed' => $recorded['processed']];
    }

    /** Clickpesa takes letters and figures only, 20 at most. */
    private function loanReference(Loan|VicobaLoan $loan): string
    {
        do {
            $reference = 'C'.substr((string) preg_replace('/[^A-Za-z0-9]/', '', $loan->loan_no), 0, 10).random_int(1000, 9999);
        } while (ClickpesaTransaction::withoutGlobalScopes()->where('order_reference', $reference)->exists());

        return $reference;
    }

    /** Ask a phone to pay an invoice of the platform. */
    public function requestInvoice(BillingInvoice $invoice, string $phone, ?int $userId): ClickpesaTransaction
    {
        if (! $this->gateway->isConfigured(self::PLATFORM)) {
            throw ValidationException::withMessages(['phone' => 'Paying by phone is not available yet. Pay by bank and send us the slip.']);
        }

        $open = $this->unfinished()->where('billing_invoice_id', $invoice->id)->latest('id')->first();
        if ($open && ! $this->hasEnded($open)) {
            throw ValidationException::withMessages(['phone' => 'A payment request is already waiting on '.$open->phone.'. Answer it, or try again in a few minutes.']);
        }

        // The earlier request may have just been paid.
        if (! in_array($invoice->refresh()->status, ['Pending', 'Overdue'], true)) {
            throw ValidationException::withMessages(['phone' => "Invoice {$invoice->invoice_no} is already ".strtolower($invoice->status).'.']);
        }

        $transaction = ClickpesaTransaction::create([
            'institution_id' => $invoice->institution_id,
            'billing_invoice_id' => $invoice->id,
            'order_reference' => 'FDINV'.$invoice->id.Str::upper(Str::random(6)),
            'amount' => $invoice->amount,
            'currency' => 'TZS',
            'phone' => ClickpesaService::normalizePhone($phone),
            'status' => 'Pending',
            'initiated_by' => $userId,
        ]);

        try {
            $result = $this->gateway->initiateUssdPush(self::PLATFORM, [
                'amount' => (string) (float) $invoice->amount,
                'currency' => 'TZS',
                'orderReference' => $transaction->order_reference,
                'phoneNumber' => $transaction->phone,
            ]);
        } catch (\Throwable $e) {
            // The prompt may still have reached the phone, so the request stays open and is checked later.
            Log::error('Invoice payment request failed', ['invoice' => $invoice->invoice_no, 'error' => $e->getMessage()]);

            throw ValidationException::withMessages(['phone' => 'The payment request could not be sent. If a prompt still arrives and you pay it, your plan will be updated.']);
        }

        $this->apply($transaction, $result);

        return $transaction->refresh();
    }

    /**
     * Ask the gateway what became of a request and record it. Null when the
     * gateway gave no usable answer.
     *
     * @return array{processed: bool, error?: bool}|null
     */
    public function confirm(ClickpesaTransaction $transaction): ?array
    {
        try {
            $payment = $this->gateway->queryPayment($this->account($transaction), $transaction->order_reference);
        } catch (\Throwable $e) {
            Log::error('Clickpesa payment could not be confirmed', ['orderReference' => $transaction->order_reference, 'error' => $e->getMessage()]);

            return null;
        }

        if (empty($payment['status']) || ($payment['orderReference'] ?? $transaction->order_reference) !== $transaction->order_reference) {
            Log::warning('Clickpesa returned an unexpected payment', ['orderReference' => $transaction->order_reference]);

            return null;
        }

        return $this->apply($transaction, $payment);
    }

    /**
     * Record what the gateway said about a payment. Safe to repeat.
     *
     * @param  array<string, mixed>  $data
     * @return array{processed: bool, error?: bool}
     */
    public function apply(ClickpesaTransaction $transaction, array $data): array
    {
        Tenant::set($transaction->institution_id);

        try {
            return DB::transaction(fn () => $this->record($transaction->id, $data));
        } catch (\Throwable $e) {
            Log::error('Clickpesa payment recording failed', ['transaction' => $transaction->id, 'error' => $e->getMessage()]);

            return ['processed' => false, 'error' => true];
        }
    }

    /**
     * Look again at requests that never got a final answer, in case the
     * gateway's own message was lost.
     *
     * @return array{checked: int, settled: int}
     */
    public function confirmUnfinished(): array
    {
        $waiting = $this->unfinished()->whereBetween('created_at', [now()->subDays(2), now()->subMinutes(self::WAIT)])->oldest('id')->limit(200)->get();
        $settled = $waiting->filter(fn (ClickpesaTransaction $transaction) => $this->confirm($transaction)['processed'] ?? false);

        return ['checked' => $waiting->count(), 'settled' => $settled->count()];
    }

    /** Payments still waiting for an answer on these invoices. */
    public function waitingFor(Collection $invoiceIds): Collection
    {
        return $this->unfinished()->whereIn('billing_invoice_id', $invoiceIds)->oldest('id')->get()->keyBy('billing_invoice_id');
    }

    private function unfinished()
    {
        return ClickpesaTransaction::withoutGlobalScopes()->whereIn('status', ['Pending', 'Processing']);
    }

    /** Whether an earlier request is over, so that a new one cannot charge the customer twice. */
    private function hasEnded(ClickpesaTransaction $transaction): bool
    {
        $this->confirm($transaction);

        return ! in_array($transaction->refresh()->status, ['Pending', 'Processing'], true)
            || $transaction->created_at->lt(now()->subMinutes(self::WAIT));
    }

    private function account(ClickpesaTransaction $transaction): int
    {
        return $transaction->billing_invoice_id ? self::PLATFORM : (int) $transaction->institution_id;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{processed: bool}
     */
    private function record(int $transactionId, array $data): array
    {
        // Locked so that two deliveries of the same event cannot both record the money.
        $transaction = ClickpesaTransaction::withoutGlobalScopes()->whereKey($transactionId)->lockForUpdate()->firstOrFail();

        if ($transaction->status === 'Success') {
            return ['processed' => false];
        }

        $status = strtoupper((string) ($data['status'] ?? 'PROCESSING'));
        $paid = in_array($status, self::PAID, true);

        $transaction->fill([
            'clickpesa_id' => $data['id'] ?? $transaction->clickpesa_id,
            'channel' => $data['channel'] ?? $transaction->channel,
            'message' => $data['message'] ?? $transaction->message,
            'payload' => $data,
            'status' => $paid ? 'Success' : (in_array($status, self::FAILED, true) ? 'Failed' : 'Processing'),
            'paid_at' => $paid ? now() : null,
        ]);

        $processed = false;
        if ($paid) {
            $amount = (float) ($data['collectedAmount'] ?? $transaction->amount);
            $problem = $transaction->billing_invoice_id
                ? $this->settleInvoice($transaction, $amount)
                : ($transaction->vicoba_loan_id ? $this->settleVicobaLoan($transaction, $amount) : $this->settleLoan($transaction, $amount));
            $processed = $problem === null;

            if ($problem) {
                $transaction->message = $problem;
                Log::warning('Mobile money received but not recorded', ['orderReference' => $transaction->order_reference, 'reason' => $problem]);
            }
        }
        $transaction->save();

        return ['processed' => $processed];
    }

    /** @return string|null Why the money could not be recorded. */
    private function settleLoan(ClickpesaTransaction $transaction, float $amount): ?string
    {
        $loan = Loan::find($transaction->loan_id);

        // Written off while the customer was paying: the money is still welcome.
        if ($loan?->status === 'Written_Off' && $amount <= app(Recoveries::class)->left($loan)) {
            app(Recoveries::class)->record($loan, $amount, today(), 'Clickpesa', 'Via Clickpesa '.$transaction->order_reference, null);

            return null;
        }

        if (! $loan || ! in_array($loan->status, ['Disbursed', 'Active'], true)) {
            return 'Received, but the loan is not open. Refund it or record it by hand.';
        }

        app(RepaymentService::class)->record(
            $loan,
            $amount,
            today(),
            'Clickpesa',
            'Via Clickpesa '.$transaction->order_reference,
            null,
            ['username' => 'clickpesa'],
            allowExcess: true,
            links: ['reference' => $transaction->order_reference],
        );
        DB::afterCommit(fn () => app(Alerts::class)->mobilePaymentReceived($loan, $amount));

        return null;
    }

    /** @return string|null Why the money could not be recorded. */
    private function settleVicobaLoan(ClickpesaTransaction $transaction, float $amount): ?string
    {
        $loan = VicobaLoan::find($transaction->vicoba_loan_id);
        if (! $loan || $loan->status !== 'Open' || $amount > (float) $loan->balance) {
            return 'Received, but the loan of the group owes less than this. Refund it or record it by hand.';
        }
        try {
            app(VicobaMoney::class)->payLoan($loan, $amount, CarbonImmutable::today(), null, 'office', $transaction->order_reference);
        } catch (\DomainException $problem) {
            return 'Received, but not recorded for the group: '.$problem->getMessage();
        }

        return null;
    }

    /** @return string|null Why the money could not be recorded. */
    private function settleInvoice(ClickpesaTransaction $transaction, float $amount): ?string
    {
        $invoice = BillingInvoice::withoutGlobalScopes()->whereKey($transaction->billing_invoice_id)->lockForUpdate()->first();

        if (! $invoice || ! in_array($invoice->status, ['Pending', 'Overdue'], true)) {
            return 'Received, but the invoice was no longer open. Refund it.';
        }

        if ($amount < (float) $invoice->amount) {
            return 'Received TZS '.number_format($amount).', less than the invoice.';
        }

        app(SubscriptionService::class)->pay($invoice, 'Mobile Money');

        return null;
    }
}
