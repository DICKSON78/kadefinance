<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Lead;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\RepaymentService;
use App\Services\Webhooks;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** The API for other systems, and what we tell them. */
class ConnectionTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->owner = $this->createStaff($this->institution, 'Director');
    }

    /** @param  list<string>  $may */
    private function key(array $may = ['read', 'clients.write', 'payments.write'], ?User $owner = null, ?\DateTimeInterface $ends = null): string
    {
        $owner ??= $this->owner;

        return ApiToken::issue($owner, $owner->institution_id, 'Website', $may, $ends)[1];
    }

    /** A request from outside, where nobody is signed in. */
    private function send(string $method, string $path, ?string $key, array $data = [], ?string $once = null): TestResponse
    {
        Tenant::clear();
        Auth::forgetGuards();

        return $this->json($method, '/api/v1'.$path, $data, array_filter(['Authorization' => $key ? 'Bearer '.$key : null, 'Idempotency-Key' => $once]));
    }

    private function endpoint(array $attributes = []): WebhookEndpoint
    {
        return WebhookEndpoint::create(['institution_id' => $this->institution->id, 'url' => 'https://93.184.216.34/hook', 'events' => ['loan.repaid'], 'secret' => 'fdsec_test', 'is_active' => true, ...$attributes]);
    }

    private function repaid(): WebhookDelivery
    {
        app(RepaymentService::class)->record($this->createDisbursedLoan($this->institution), 1000, today(), 'Bank', null, $this->owner->id);

        return WebhookDelivery::withoutGlobalScopes()->sole();
    }

    public function test_nobody_comes_in_without_a_working_key(): void
    {
        $this->send('GET', '/me', null)->assertUnauthorized();
        $this->send('GET', '/me', 'fd_wrong')->assertUnauthorized();
        $this->send('GET', '/me', $this->key(ends: now()->subMinute()))->assertUnauthorized();

        $key = $this->key();
        $this->send('GET', '/me', $key)->assertOk()->assertJsonPath('data.institution', $this->institution->name);
        $this->owner->update(['is_active' => false]);
        $this->send('GET', '/me', $key)->assertUnauthorized();
    }

    public function test_a_key_does_only_what_it_may_and_what_its_owner_may(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $payment = ['amount' => 1000, 'method' => 'Bank', 'reference' => 'TX1'];

        $this->send('POST', "/loans/{$loan->loan_no}/payments", $this->key(['read']), $payment, 'a')->assertForbidden();
        $this->send('GET', '/loans', $this->key(['payments.write']))->assertForbidden();
        // An auditor-like owner without the right to receive money cannot give it to a key.
        $this->send('POST', "/loans/{$loan->loan_no}/payments", $this->key(owner: $this->createStaff($this->institution, 'HR')), $payment, 'b')->assertForbidden();
        $this->assertSame(0, LoanRepayment::count());
    }

    public function test_a_key_sees_only_its_own_institution(): void
    {
        $mine = $this->createDisbursedLoan($this->institution);
        $other = $this->createInstitution('OTH');
        $theirs = $this->createDisbursedLoan($other);
        $key = $this->key();

        $this->send('GET', '/loans', $key)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.loan_no', $mine->loan_no);
        $this->send('GET', "/loans/{$theirs->loan_no}", $key)->assertNotFound();
        $this->send('POST', "/loans/{$theirs->loan_no}/payments", $key, ['amount' => 1000, 'method' => 'Bank', 'reference' => 'TX1'], 'a')->assertNotFound();
        $this->send('GET', '/clients/'.Client::withoutGlobalScopes()->findOrFail($theirs->client_id)->client_no, $key)->assertNotFound();
    }

    public function test_a_payment_sent_twice_is_recorded_once(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $key = $this->key();
        $data = ['amount' => 30000, 'method' => 'Mobile_Money', 'reference' => 'TX1'];

        $first = $this->send('POST', "/loans/{$loan->loan_no}/payments", $key, $data, 'pay-1')->assertCreated()->assertJsonPath('data.interest', 30000);
        $again = $this->send('POST', "/loans/{$loan->loan_no}/payments", $key, $data, 'pay-1')->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($first->getContent(), $again->getContent());
        $this->send('POST', "/loans/{$loan->loan_no}/payments", $key, ['amount' => 50000] + $data, 'pay-1')->assertUnprocessable();
        $this->send('POST', "/loans/{$loan->loan_no}/payments", $key, $data)->assertBadRequest();

        $this->assertSame(1, LoanRepayment::count());
    }

    public function test_a_refused_payment_leaves_the_key_free_to_try_again(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $key = $this->key();
        $data = ['amount' => 9000000, 'method' => 'Bank', 'reference' => 'TX1'];

        $this->send('POST', "/loans/{$loan->loan_no}/payments", $key, $data, 'pay-1')->assertUnprocessable()->assertJsonValidationErrors('amount');
        $this->assertSame([0, 0], [LoanRepayment::count(), DB::table('api_replies')->count()]);
        $this->send('POST', "/loans/{$loan->loan_no}/payments", $key, ['amount' => 1000] + $data, 'pay-1')->assertCreated();
    }

    public function test_cash_is_not_taken_through_the_api(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);

        $this->send('POST', "/loans/{$loan->loan_no}/payments", $this->key(), ['amount' => 1000, 'method' => 'Cash', 'reference' => 'x'], 'a')->assertJsonValidationErrors('method');
    }

    public function test_a_borrower_is_added_and_read_back(): void
    {
        $key = $this->key();
        $number = $this->send('POST', '/clients', $key, ['first_name' => 'Asha', 'last_name' => 'Juma', 'gender' => 'Female', 'phone' => '0712000000'], 'c1')->assertCreated()->json('data.client_no');

        $this->send('GET', "/clients/{$number}", $key)->assertOk()->assertJsonPath('data.first_name', 'Asha');
        $this->assertSame($this->institution->id, Client::withoutGlobalScopes()->where('client_no', $number)->sole()->institution_id);
    }

    public function test_the_api_answers_what_clears_a_loan(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);

        $this->send('GET', "/loans/{$loan->loan_no}/payoff", $this->key())->assertOk()->assertJsonPath('data.amount', 330000);
        $this->send('GET', "/loans/{$loan->loan_no}", $this->key())->assertOk()->assertJsonCount(3, 'data.schedule');
    }

    public function test_the_key_is_shown_once_and_only_its_hash_is_kept(): void
    {
        $this->actingAs($this->owner)->post(route('connections.keys.store'), ['name' => 'Website', 'permissions' => ['read']])->assertSessionHasNoErrors();
        $key = session('new_key');

        $this->get(route('connections.index'))->assertOk()->assertSee($key);
        $this->get(route('connections.index'))->assertOk()->assertDontSee($key)->assertSee('Website');
        $this->assertSame(ApiToken::hash($key), ApiToken::sole()->token);
        $this->delete(route('connections.keys.destroy', ApiToken::sole()->id))->assertSessionHasNoErrors();
        $this->send('GET', '/me', $key)->assertUnauthorized();
    }

    public function test_connections_are_for_those_who_run_the_institution(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('connections.index'))->assertForbidden();
        $this->post(route('connections.keys.store'), ['name' => 'x', 'permissions' => ['read']])->assertForbidden();
    }

    public function test_a_message_is_signed_and_sent_to_those_who_asked_for_it(): void
    {
        Http::fake(['*' => Http::response('', 204)]);
        $this->endpoint(['events' => ['loan.disbursed'], 'url' => 'https://93.184.216.34/other']);
        $this->endpoint();
        $this->repaid();

        $this->assertSame(1, app(Webhooks::class)->send());

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            preg_match('/^t=(\d+),v1=(\w+)$/', $request->header('X-FedhaDesk-Signature')[0], $signature);

            return hash_equals(hash_hmac('sha256', $signature[1].'.'.$request->body(), 'fdsec_test'), $signature[2])
                && $request['event'] === 'loan.repaid' && $request['data']['payment']['amount'] === 1000;
        });
        $this->assertSame(0, app(Webhooks::class)->send());
    }

    public function test_a_message_that_fails_is_tried_again_later_and_then_given_up(): void
    {
        Http::fake(fn () => throw new ConnectionException('down'));
        $this->endpoint();
        $delivery = $this->repaid();

        app(Webhooks::class)->send();
        app(Webhooks::class)->send();
        $this->assertSame(['Waiting', 1], [$delivery->refresh()->status, $delivery->attempts]);

        for ($try = 0; $try < 10; $try++) {
            $this->travel(2)->days();
            app(Webhooks::class)->send();
        }
        $this->assertSame(['Failed', null], [$delivery->refresh()->status, $delivery->next_try_at]);
        $this->actingAs($this->owner)->get(route('connections.index'))->assertOk()->assertSee('could not be reached');
    }

    public function test_nothing_is_told_when_the_work_is_undone(): void
    {
        $this->endpoint();
        $loan = $this->createDisbursedLoan($this->institution);

        try {
            DB::transaction(function () use ($loan): void {
                app(RepaymentService::class)->record($loan, 1000, today(), 'Bank', null, $this->owner->id);
                throw new \RuntimeException('Power cut');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, WebhookDelivery::withoutGlobalScopes()->count());
    }

    /** @return array<string, array{string}> */
    public static function privateAddresses(): array
    {
        return ['this machine' => ['https://127.0.0.1/x'], 'office network' => ['https://192.168.1.10/x'], 'cloud metadata' => ['https://169.254.169.254/latest'], 'without encryption' => ['http://93.184.216.34/x'], 'with a password' => ['https://a:b@93.184.216.34/x'], 'another scheme' => ['file:///etc/passwd']];
    }

    #[DataProvider('privateAddresses')]
    public function test_an_address_inside_a_private_network_is_refused(string $url): void
    {
        $this->actingAs($this->owner)->post(route('connections.addresses.store'), ['url' => $url, 'events' => ['loan.repaid']])->assertSessionHasErrors('url');
        $this->assertSame(0, WebhookEndpoint::count());

        // The same holds when a message is sent, however the address got there.
        Http::fake();
        $this->endpoint(['url' => $url]);
        $this->repaid();
        app(Webhooks::class)->send();
        Http::assertNothingSent();
    }

    public function test_addresses_and_messages_of_another_institution_cannot_be_reached(): void
    {
        $endpoint = $this->endpoint();
        $delivery = $this->repaid();
        [$token] = ApiToken::issue($this->owner, $this->institution->id, 'Website', ['read'], null);

        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('connections.index'))->assertOk()->assertDontSee('93.184.216.34')->assertDontSee('Website');
        $this->delete(route('connections.addresses.destroy', $endpoint))->assertNotFound();
        $this->post(route('connections.messages.send', $delivery))->assertNotFound();
        $this->delete(route('connections.keys.destroy', $token->id))->assertNotFound();
    }

    private function savings(Institution $institution, string $number): SavingsAccount
    {
        $product = SavingsProduct::create(['name' => 'Savings', 'code' => 'S-'.$number, 'interest_rate' => 0, 'min_deposit' => 1000, 'is_active' => true, 'institution_id' => $institution->id]);

        return SavingsAccount::create(['account_no' => $number, 'client_id' => $this->createClient($institution)->id, 'product_id' => $product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => '2026-01-01', 'institution_id' => $institution->id]);
    }

    public function test_a_deposit_reaches_the_account_once_and_shows_in_its_movements(): void
    {
        $account = $this->savings($this->institution, 'SA-1');
        $key = $this->key(['read', 'savings.write']);
        $data = ['amount' => 5000, 'method' => 'Mobile_Money', 'reference' => 'MP123'];

        $this->send('POST', '/savings/SA-1/deposits', $key, $data, 'd1')->assertCreated()->assertJsonPath('data.account.balance', 5000);
        $this->send('POST', '/savings/SA-1/deposits', $key, $data, 'd1')->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertEquals(5000, $account->fresh()->balance);

        $this->send('GET', '/savings/SA-1', $key)->assertOk()->assertJsonPath('data.balance', 5000);
        $this->send('GET', '/savings/SA-1/transactions', $key)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.adds', true)->assertJsonPath('data.0.description', 'Deposit, reference MP123');
    }

    public function test_a_deposit_is_refused_when_it_should_be(): void
    {
        $account = $this->savings($this->institution, 'SA-1');
        $this->savings($this->createInstitution('OTH'), 'SA-2');
        $key = $this->key(['read', 'savings.write']);
        $data = ['amount' => 5000, 'method' => 'Bank', 'reference' => 'B1'];

        $this->send('POST', '/savings/SA-1/deposits', $this->key(['read']), $data, 'a')->assertForbidden();
        $this->send('POST', '/savings/SA-1/deposits', $this->key(['savings.write'], $this->createStaff($this->institution, 'Loan Officer')), $data, 'b')->assertForbidden();
        $this->send('POST', '/savings/SA-2/deposits', $key, $data, 'c')->assertNotFound();
        $this->send('GET', '/savings/SA-2/transactions', $key)->assertNotFound();
        $this->send('POST', '/savings/SA-1/deposits', $key, ['method' => 'Cash'] + $data, 'd')->assertJsonValidationErrors('method');
        $this->send('POST', '/savings/SA-1/deposits', $key, ['amount' => 900] + $data, 'e')->assertJsonValidationErrors('amount');
        $account->update(['status' => 'Closed']);
        $this->send('POST', '/savings/SA-1/deposits', $key, $data, 'f')->assertJsonValidationErrors('amount');
        $this->assertEquals(0, $account->fresh()->balance);
    }

    public function test_a_website_adds_a_lead_with_our_own_product_and_branch_only(): void
    {
        $product = $this->createLoanProduct($this->institution, ['code' => 'BIZ']);
        $this->createLoanProduct($this->createInstitution('OTH'), ['code' => 'THEIRS']);
        $key = $this->key(['read', 'leads.write']);
        $person = ['first_name' => 'Asha', 'last_name' => 'Juma', 'phone' => '0712000000', 'amount' => 500000];

        $this->send('POST', '/leads', $key, $person + ['product' => 'BIZ'], 'l1')->assertCreated()->assertJsonPath('data.product', 'BIZ')->assertJsonPath('data.status', 'New');
        $lead = Lead::withoutGlobalScopes()->sole();
        $this->assertSame([$this->institution->id, $product->id, 'Web'], [$lead->institution_id, $lead->product_id, $lead->source]);

        $this->send('POST', '/leads', $key, $person + ['product' => 'THEIRS'], 'l2')->assertJsonValidationErrors('product');
        $this->send('POST', '/leads', $this->key(['read']), $person, 'l3')->assertForbidden();
    }

    public function test_branches_of_this_institution_are_listed(): void
    {
        Branch::create(['name' => 'Kariakoo', 'code' => 'KRK', 'institution_id' => $this->institution->id, 'is_active' => true]);
        Branch::create(['name' => 'Other', 'code' => 'OTB', 'institution_id' => $this->createInstitution('OTH')->id, 'is_active' => true]);

        $codes = $this->send('GET', '/branches', $this->key())->assertOk()->json('data.*.code');
        $this->assertContains('KRK', $codes);
        $this->assertNotContains('OTB', $codes);
    }
}
