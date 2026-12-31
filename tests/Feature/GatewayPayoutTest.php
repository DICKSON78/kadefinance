<?php

namespace Tests\Feature;

use App\Models\GatewayPayout;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\MoneySending;
use App\Services\ClickpesaService;
use App\Services\GatewayPayouts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class GatewayPayoutTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-10 10:00');
        Cache::flush();
        $this->institution = $this->createInstitution();
        foreach (['clickpesa_enabled' => '1', 'clickpesa_client_id' => 'id', 'clickpesa_api_key' => 'key', GatewayPayouts::SETTING => '1'] as $key => $value) {
            InstitutionSetting::setValue($this->institution->id, $key, $value);
        }
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    /** @param  array<string, mixed>  $answers  Path of the gateway => what it answers. */
    private function gateway(array $answers = []): void
    {
        $base = ClickpesaService::API_BASE;
        $preview = ['amount' => 300000, 'balance' => 5000000, 'fee' => 1500, 'receiver' => ['accountName' => 'BOB J CLIENT', 'nameLookupStatus' => 'RESOLVED']];
        Http::preventStrayRequests();
        Http::fake(collect([
            '/generate-token' => ['success' => true, 'token' => 'abc'],
            '/list/banks' => [['name' => 'CRDB BANK PLC', 'bic' => 'CORUTZTZ'], ['name' => 'NMB BANK PLC', 'bic' => 'NMIBTZTZ']],
            '/payouts/preview-bank-payout' => $preview, '/payouts/preview-mobile-money-payout' => $preview,
            '/payouts/create-bank-payout' => ['id' => 'x1', 'status' => 'PROCESSING', 'fee' => 1500],
            ...$answers,
        ])->mapWithKeys(fn ($answer, $path) => [$base.$path => is_array($answer) ? Http::response($answer) : $answer])->all());
    }

    private function approved(): Loan
    {
        return $this->createLoan($this->institution, ['status' => 'Approved', 'product_id' => $this->createLoanProduct($this->institution, ['code' => uniqid()])->id]);
    }

    private function send(Loan $loan, array $changes = [])
    {
        return $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', 'through_gateway' => 1, 'payment_method' => 'Bank', 'payout_provider' => 'crdb', 'payout_account' => '0150111222333', 'payout_name' => 'Bob Client', ...$changes]);
    }

    public function test_money_goes_to_the_bank_and_is_confirmed_when_the_gateway_says_so(): void
    {
        $this->gateway();
        $loan = $this->approved();
        $this->send($loan)->assertSessionHasNoErrors();

        $payout = GatewayPayout::sole();
        $this->assertSame([GatewayPayout::ON_THE_WAY, 'CORUTZTZ', 300000.0], [$payout->status, $payout->bic, $payout->amount]);
        $this->assertSame(MoneySending::SENT, $payout->sending->status);
        $this->assertJournal(['1500' => 300000, '1400' => -300000], 'loan_disbursement', $loan->id);
        Http::assertSent(fn ($request) => str_ends_with($request->url(), 'create-bank-payout') && $request['orderReference'] === $payout->order_reference && $request['amount'] === 300000 && $request['accountNumber'] === '0150111222333' && strlen($payout->order_reference) <= 20);

        $this->gateway(['/payouts/'.$payout->order_reference => [['orderReference' => $payout->order_reference, 'status' => 'SUCCESS', 'fee' => 1500]]]);
        $this->travel(5)->minutes();
        app(GatewayPayouts::class)->askAll();
        app(GatewayPayouts::class)->ask($payout->fresh());

        $this->assertSame([GatewayPayout::ARRIVED, MoneySending::RECEIVED], [$payout->fresh()->status, $payout->sending->fresh()->status]);
        $this->assertJournal(['6300' => 1500, '1400' => -1500], 'gateway_fee', $payout->id);
        $this->post(route('loans.undo_payout', $loan), ['reason' => 'x'])->assertSessionHasErrors('general');
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('ClickPesa: Arrived');
    }

    public function test_a_refusal_leaves_the_loan_and_the_books_as_they_were(): void
    {
        $this->gateway(['/payouts/create-bank-payout' => Http::response(['message' => 'Account is closed'], 400)]);
        $loan = $this->approved();
        $this->send($loan)->assertSessionHasErrors('general');

        $this->assertSame('Approved', $loan->fresh()->status);
        $this->assertSame([GatewayPayout::FAILED, MoneySending::TAKEN_BACK], [GatewayPayout::sole()->status, MoneySending::sole()->status]);
        $this->assertSame(0.0, $this->held('1400'));
    }

    public function test_silence_is_asked_about_and_never_sent_twice(): void
    {
        $this->gateway(['/payouts/create-bank-payout' => fn () => throw new ConnectionException('timeout')]);
        $loan = $this->approved();
        $this->send($loan)->assertSessionHasNoErrors();
        $payout = GatewayPayout::sole();
        $this->assertSame([GatewayPayout::WAITING, 'Disbursed'], [$payout->status, $loan->fresh()->status]);
        $this->post(route('loans.undo_payout', $loan), ['reason' => 'x'])->assertSessionHasErrors('general');

        // Unknown to the gateway: only after a while is it sure that the order never came in.
        Http::swap(new Factory);
        $this->gateway(['/payouts/'.$payout->order_reference => Http::response(['message' => 'Not found'], 404)]);
        app(GatewayPayouts::class)->ask($payout);
        $this->assertSame(GatewayPayout::WAITING, $payout->fresh()->status);
        $this->travel(20)->minutes();
        app(GatewayPayouts::class)->askAll();
        $this->assertSame([GatewayPayout::FAILED, 'Approved'], [$payout->fresh()->status, $loan->fresh()->status]);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'create-'));
    }

    public function test_money_that_comes_back_later_needs_a_person_when_the_loan_moved_on(): void
    {
        $this->gateway();
        $loan = $this->approved();
        $this->send($loan)->assertSessionHasNoErrors();
        $this->post(route('loans.repay', $loan), ['amount' => 1000, 'payment_method' => 'Cash', 'payment_date' => '2026-07-10'])->assertSessionHasNoErrors();
        $payout = GatewayPayout::sole();
        $this->gateway(['/payouts/'.$payout->order_reference => [['orderReference' => $payout->order_reference, 'status' => 'REVERSED']]]);

        // The message itself is not believed: the gateway is asked.
        $this->postJson('/clickpesa/webhook', ['event' => 'PAYOUT REVERSED', 'data' => ['orderReference' => $payout->order_reference, 'status' => 'SUCCESS']])->assertOk();

        $this->assertSame([GatewayPayout::FAILED, MoneySending::NOT_RECEIVED, 'Active'], [$payout->fresh()->status, $payout->sending->fresh()->status, str_replace('Disbursed', 'Active', $loan->fresh()->status)]);
    }

    public function test_another_name_has_to_be_explained_and_nothing_is_sent(): void
    {
        $this->gateway(['/payouts/preview-bank-payout' => ['fee' => 1500, 'balance' => 5000000, 'receiver' => ['accountName' => 'ASHA MUSSA', 'nameLookupStatus' => 'RESOLVED']]]);
        $loan = $this->approved();
        $this->postJson(route('loans.look_at_account', $loan), ['payment_method' => 'Bank', 'payout_provider' => 'crdb', 'payout_account' => '0150111222333', 'payout_name' => 'Bob Client'])
            ->assertOk()->assertJson(['ok' => true, 'name' => 'ASHA MUSSA', 'same' => false, 'fee' => 1500]);
        $this->send($loan)->assertSessionHasErrors('payout_note');
        $this->assertSame('Approved', $loan->fresh()->status);
        $this->assertDatabaseCount('gateway_payouts', 0);
        $this->send($loan, ['payout_note' => 'Account of the wife'])->assertSessionHasNoErrors();
    }

    /** @return array<string, array{array<string, string>, array<string, mixed>, array<string, mixed>}> */
    public static function refusals(): array
    {
        return [
            'too little in the account' => [[], ['/payouts/preview-bank-payout' => ['fee' => 1500, 'balance' => 300000, 'receiver' => ['accountName' => 'BOB CLIENT']]], []],
            'more than the settings allow' => [[GatewayPayouts::LARGEST => '100000'], [], []],
            'switched off' => [[GatewayPayouts::SETTING => '0'], [], []],
            'a bank it does not reach' => [[], [], ['payout_provider' => 'tib']],
            'a day that is over' => [[], [], ['disbursement_date' => '2026-07-09']],
        ];
    }

    #[DataProvider('refusals')]
    public function test_nothing_is_booked_when_it_cannot_be_sent(array $settings, array $answers, array $form): void
    {
        foreach ($settings as $key => $value) {
            InstitutionSetting::setValue($this->institution->id, $key, $value);
        }
        $this->gateway($answers);
        $loan = $this->approved();
        $loan->update(['application_date' => '2026-07-01']);

        $this->send($loan, $form)->assertSessionHasErrors('general');
        $this->assertSame('Approved', $loan->fresh()->status);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'create-'));
    }

    public function test_one_payout_a_minute(): void
    {
        $this->gateway();
        $this->send($this->approved())->assertSessionHasNoErrors();
        $this->send($second = $this->approved(), ['payout_account' => '0150444555666'])->assertSessionHasErrors('general');
        $this->travel(61)->seconds();
        $this->send($second, ['payout_account' => '0150444555666'])->assertSessionHasNoErrors();
    }

    public function test_names_are_compared_the_way_banks_write_them(): void
    {
        $this->assertTrue(GatewayPayouts::isSameName('MUSHI ROSE A', 'Rose Mushi'));
        $this->assertFalse(GatewayPayouts::isSameName('ROSE KIMARO', 'Rose Mushi'));
        $this->assertFalse(GatewayPayouts::isSameName('', 'Rose Mushi'));
        $this->assertSame(hash_hmac('sha256', '{"a":{"x":1,"y":2},"b":"z"}', 'k'), ClickpesaService::checksum(['b' => 'z', 'a' => ['y' => 2, 'x' => 1], 'checksum' => 'old'], 'k'));
    }

    private function held(string $code): float
    {
        return $this->accountBalance($this->institution, $code);
    }
}
