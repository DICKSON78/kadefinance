<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClickpesaTransaction;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ClickpesaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    private function scaffold(): array
    {
        $institution = Institution::create(['name' => 'Click MFI', 'code' => 'CLK', 'is_active' => true]);
        $user = User::create([
            'name' => 'Click Admin', 'username' => 'click-admin', 'email' => 'click@test.co.tz',
            'password' => bcrypt('password'), 'institution_id' => $institution->id, 'is_active' => true,
        ]);
        $client = Client::create([
            'client_no' => 'CUS-CLK-00001',
            'first_name' => 'M-Pesa', 'last_name' => 'Payer',
            'gender' => 'Male', 'phone' => '0712345678',
            'institution_id' => $institution->id, 'is_active' => true,
        ]);
        $product = LoanProduct::create([
            'name' => 'Mobile Loan', 'code' => 'MOB', 'interest_rate' => 10,
            'rate_frequency' => 'monthly', 'interest_method' => 'flat',
            'repayment_frequency' => 'monthly',
            'institution_id' => $institution->id, 'is_active' => true,
        ]);
        $loan = Loan::create([
            'loan_no' => 'LN-CLK-00001', 'product_id' => $product->id, 'client_id' => $client->id,
            'applied_amount' => 5000000, 'approved_amount' => 5000000, 'disbursed_amount' => 5000000,
            'tenor' => 10, 'interest_rate' => 10, 'status' => 'Disbursed',
            'institution_id' => $institution->id,
        ]);
        RepaymentSchedule::create([
            'loan_id' => $loan->id, 'installment_no' => 1,
            'due_date' => now()->addMonth()->toDateString(),
            'principal' => 500000, 'interest' => 50000, 'total' => 550000,
            'balance' => 550000, 'status' => 'Pending',
            'institution_id' => $institution->id,
        ]);

        InstitutionSetting::setValue($institution->id, 'clickpesa_enabled', '1');
        InstitutionSetting::setValue($institution->id, 'clickpesa_client_id', 'client-123');
        InstitutionSetting::setValue($institution->id, 'clickpesa_api_key', 'secret-key');

        return compact('institution', 'user', 'client', 'loan');
    }

    private function fakeGateway(): void
    {
        Http::fake([
            'https://api.clickpesa.com/third-parties/generate-token' => Http::response([
                'success' => true, 'token' => 'Bearer fake-jwt-token',
            ]),
            'https://api.clickpesa.com/third-parties/payments/initiate-ussd-push-request' => Http::response([
                'id' => 'CPTXN123', 'status' => 'PROCESSING', 'channel' => 'M-PESA',
                'orderReference' => 'CREF-123', 'collectedAmount' => '550000',
                'collectedCurrency' => 'TZS', 'createdAt' => now()->toISOString(),
            ], 200),
        ]);
    }

    public function test_repay_via_clickpesa_creates_pending_transaction_and_sends_push(): void
    {
        extract($this->scaffold());
        $this->actingAs($user);
        $this->fakeGateway();

        $response = $this->post(route('loans.repay', $loan), [
            'amount' => 550000,
            'payment_method' => 'Clickpesa',
            'payment_date' => today()->toDateString(),
        ]);

        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('info');

        $this->assertSame(1, ClickpesaTransaction::count());
        $transaction = ClickpesaTransaction::first();
        $this->assertSame('Processing', $transaction->status);
        $this->assertSame('CPTXN123', $transaction->clickpesa_id);
        $this->assertSame('255712345678', $transaction->phone);
        $this->assertSame(550000.0, (float) $transaction->amount);
        $this->assertSame(0, LoanRepayment::count());

        Http::assertSent(fn ($request) => str_contains($request->url(), 'initiate-ussd-push-request') && $request['phoneNumber'] === '255712345678' && $request['amount'] === '550000');
    }

    public function test_repay_via_clickpesa_requires_configured_gateway(): void
    {
        extract($this->scaffold());

        InstitutionSetting::setValue($institution->id, 'clickpesa_enabled', '0');

        $this->actingAs($user);

        $response = $this->post(route('loans.repay', $loan), [
            'amount' => 550000,
            'payment_method' => 'Clickpesa',
            'payment_date' => today()->toDateString(),
        ]);

        $response->assertSessionHasErrors('general');
        $this->assertSame(0, ClickpesaTransaction::count());
    }

    public function test_webhook_records_repayment_and_is_idempotent(): void
    {
        extract($this->scaffold());

        $transaction = ClickpesaTransaction::create([
            'institution_id' => $institution->id,
            'loan_id' => $loan->id,
            'client_id' => $client->id,
            'order_reference' => 'CREFTEST123456',
            'amount' => 550000,
            'currency' => 'TZS',
            'status' => 'Pending',
        ]);

        $payload = fn () => [
            'event' => 'PAYMENT RECEIVED',
            'data' => [
                'id' => 'CPPAY9',
                'status' => 'SUCCESS',
                'channel' => 'M-PESA',
                'orderReference' => 'CREFTEST123456',
                'collectedAmount' => 550000,
                'collectedCurrency' => 'TZS',
                'message' => 'Paid',
            ],
        ];

        $first = $this->postJson('/clickpesa/webhook', $payload());
        $first->assertOk();
        $this->assertSame('ok', $first->json('status'));

        $transaction->refresh();
        $this->assertSame('Success', $transaction->status);
        $this->assertNotNull($transaction->paid_at);
        $this->assertDatabaseHas('loan_repayments', [
            'loan_id' => $loan->id, 'amount' => 550000, 'payment_method' => 'Clickpesa',
        ]);
        $this->assertSame(1, LoanRepayment::count());

        $second = $this->postJson('/clickpesa/webhook', $payload());
        $second->assertOk();
        $this->assertSame('ok', $second->json('status'));
        $this->assertSame(1, LoanRepayment::count());
    }

    public function test_webhook_accepts_amount_from_payload_order_reference(): void
    {
        extract($this->scaffold());

        ClickpesaTransaction::create([
            'institution_id' => $institution->id,
            'loan_id' => $loan->id,
            'client_id' => $client->id,
            'order_reference' => 'ORDRABC000001',
            'amount' => 50000,
            'currency' => 'TZS',
            'status' => 'Pending',
        ]);

        $response = $this->postJson('/clickpesa/webhook', [
            'event' => 'PAYMENT RECEIVED',
            'data' => ['orderReference' => 'ORDRABC000001', 'status' => 'SUCCESS', 'collectedAmount' => 550000],
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('loan_repayments', [
            'loan_id' => $loan->id, 'amount' => 550000, 'payment_method' => 'Clickpesa',
        ]);
    }

    public function test_webhook_ignores_unknown_order_reference(): void
    {
        $response = $this->postJson('/clickpesa/webhook', [
            'event' => 'PAYMENT RECEIVED',
            'data' => ['orderReference' => 'UNKNOWN00001', 'status' => 'SUCCESS'],
        ]);

        $response->assertOk();
        $this->assertSame('ignored', $response->json('status'));
    }

    public function test_webhook_rejects_on_secret_mismatch(): void
    {
        extract($this->scaffold());
        InstitutionSetting::setValue($institution->id, 'clickpesa_webhook_secret', 's3cret');

        ClickpesaTransaction::create([
            'institution_id' => $institution->id,
            'loan_id' => $loan->id,
            'client_id' => $client->id,
            'order_reference' => 'SECRETTEST001',
            'amount' => 550000,
            'currency' => 'TZS',
            'status' => 'Pending',
        ]);

        $response = $this->postJson('/clickpesa/webhook', [
            'event' => 'PAYMENT RECEIVED',
            'data' => ['orderReference' => 'SECRETTEST001', 'status' => 'SUCCESS', 'collectedAmount' => 550000],
        ]);

        $response->assertStatus(403);
        $this->assertSame(0, LoanRepayment::count());

        $ok = $this->postJson('/clickpesa/webhook', [
            'event' => 'PAYMENT RECEIVED',
            'data' => ['orderReference' => 'SECRETTEST001', 'status' => 'SUCCESS', 'collectedAmount' => 550000],
        ], ['X-Clickpesa-Secret' => 's3cret']);

        $ok->assertOk();
        $this->assertSame(1, LoanRepayment::count());
    }

    public function test_webhook_marks_failed_payment(): void
    {
        extract($this->scaffold());

        $transaction = ClickpesaTransaction::create([
            'institution_id' => $institution->id,
            'loan_id' => $loan->id,
            'client_id' => $client->id,
            'order_reference' => 'FAILEDTEST001',
            'amount' => 550000,
            'currency' => 'TZS',
            'status' => 'Processing',
        ]);

        $response = $this->postJson('/clickpesa/webhook', [
            'event' => 'PAYMENT FAILED',
            'data' => ['orderReference' => 'FAILEDTEST001', 'status' => 'FAILED', 'message' => 'Insufficient balance'],
        ]);

        $response->assertOk();
        $this->assertSame('Failed', $transaction->fresh()->status);
        $this->assertSame(0, LoanRepayment::count());
    }
}