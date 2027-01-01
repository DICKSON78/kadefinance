<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\BillingInvoice;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\JournalEntry;
use App\Models\Plan;
use App\Models\Sector;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Ward;
use App\Services\ClickpesaService;
use App\Services\GatewayPayments;
use App\Services\SmsService;
use App\Services\TwoFactor;
use App\Support\ErrorAlert;
use App\Support\Totp;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ProvisioningRuleSeeder;
use Database\Seeders\StatutoryPayrollSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class GoLiveTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = Institution::create(['name' => 'Live MFI', 'code' => 'LIV', 'is_active' => true]);
        $this->director = $this->user('Director', 'director@live.test');
    }

    private function user(string $type, string $email): User
    {
        return User::create([
            'name' => $type, 'username' => strstr($email, '@', true), 'email' => $email, 'password' => 'Ndizi-Mbivu-7',
            'account_type' => $type, 'institution_id' => $this->institution->id, 'is_active' => true,
        ]);
    }

    /** @return list<string> Recovery codes. */
    private function turnOnTwoFactor(User $user): array
    {
        $service = app(TwoFactor::class);
        $service->start($user);
        $codes = $service->confirm($user, Totp::code($user->two_factor_secret, Totp::step()));
        $this->travel(1)->minutes();

        return $codes;
    }

    private function invoice(): BillingInvoice
    {
        $plan = Plan::create(['code' => 'GROWTH', 'name' => 'Growth', 'monthly_price' => 75000, 'annual_discount_pct' => 0, 'features' => [], 'is_active' => true]);
        $subscription = Subscription::create(['institution_id' => $this->institution->id, 'plan_id' => $plan->id, 'start_date' => today(), 'status' => 'Pending', 'price_per_month' => 75000, 'billing_months' => 1]);

        return BillingInvoice::create([
            'institution_id' => $this->institution->id, 'subscription_id' => $subscription->id, 'invoice_no' => 'INV-2026-0001',
            'billing_period' => '2026-12', 'amount' => 75000, 'status' => 'Pending', 'issued_at' => today(), 'due_date' => today()->addWeek(),
        ]);
    }

    private function platformGateway(string $status, int $collected = 75000): void
    {
        config(['clickpesa.enabled' => true, 'clickpesa.client_id' => 'platform', 'clickpesa.api_key' => 'platform-key']);
        Http::fake([
            '*/generate-token' => Http::response(['success' => true, 'token' => 'jwt']),
            '*/payments/initiate-ussd-push-request' => Http::response(['id' => 'P1', 'status' => 'PROCESSING']),
            '*/payments/*' => Http::response([['id' => 'P1', 'status' => $status, 'collectedAmount' => (string) $collected]]),
        ]);
    }

    /** Test values of RFC 6238, appendix B, cut to six digits. */
    public function test_codes_match_the_published_standard(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));
        $this->assertSame('353130', Totp::code($secret, intdiv(20000000000, 30)));
    }

    public function test_a_user_turns_on_two_step_sign_in_with_their_password_and_a_code(): void
    {
        $this->actingAs($this->director)->post(route('users.two_factor.start'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertNull($this->director->fresh()->two_factor_secret);

        $this->post(route('users.two_factor.start'), ['password' => 'Ndizi-Mbivu-7'])->assertSessionHasNoErrors();
        $secret = $this->director->fresh()->two_factor_secret;
        $this->get(route('users.profile'))->assertOk()->assertSee(trim(chunk_split($secret, 4, ' ')));

        $wrong = Totp::code($secret, Totp::step() + 50);
        $this->post(route('users.two_factor.confirm'), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertFalse($this->director->fresh()->usesTwoFactor());

        $this->post(route('users.two_factor.confirm'), ['code' => Totp::code($secret, Totp::step())])->assertSessionHas('recovery_codes');
        $this->assertTrue($this->director->fresh()->usesTwoFactor());
    }

    public function test_the_password_alone_no_longer_signs_in(): void
    {
        $this->turnOnTwoFactor($this->director);

        $this->post(route('login.post'), ['email' => 'director@live.test', 'password' => 'Ndizi-Mbivu-7'])->assertRedirect(route('login.code'));
        $this->assertGuest();
        $this->get(route('login.code'))->assertOk();
        $this->post(route('login.code.post'), ['code' => '000000x'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $code = Totp::code($this->director->fresh()->two_factor_secret, Totp::step());
        $this->post(route('login.code.post'), ['code' => $code])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->director);
        $this->assertFalse(app(TwoFactor::class)->accepts($this->director, $code), 'A code must not work twice.');
    }

    public function test_a_recovery_code_works_once(): void
    {
        [$code] = $this->turnOnTwoFactor($this->director);
        $service = app(TwoFactor::class);

        $this->assertTrue($service->accepts($this->director, $code));
        $this->assertFalse($service->accepts($this->director, $code));
        $this->assertCount(7, $this->director->fresh()->two_factor_recovery_codes);
    }

    public function test_the_code_page_is_closed_without_the_password(): void
    {
        $this->get(route('login.code'))->assertRedirect(route('login'));
        $this->turnOnTwoFactor($this->director);

        $this->withSession([LoginController::WAITING => ['id' => $this->director->id, 'until' => now()->subMinute()->timestamp]])
            ->post(route('login.code.post'), ['code' => Totp::code($this->director->two_factor_secret, Totp::step())])
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_guessing_codes_is_stopped(): void
    {
        $this->turnOnTwoFactor($this->director);
        $this->post(route('login.post'), ['email' => 'director@live.test', 'password' => 'Ndizi-Mbivu-7']);

        foreach (range(1, 5) as $try) {
            $this->post(route('login.code.post'), ['code' => 'nope'.$try])->assertStatus(302);
        }
        $this->post(route('login.code.post'), ['code' => 'nope'])->assertStatus(429)->assertSee('Too many tries');
    }

    public function test_only_the_director_resets_it_for_staff_who_lost_the_phone(): void
    {
        $cashier = $this->user('Cashier', 'cashier@live.test');
        $this->turnOnTwoFactor($cashier);

        $this->actingAs($this->user('Accountant', 'accountant@live.test'))->delete(route('users.two_factor.reset', $cashier))->assertForbidden();
        $this->assertTrue($cashier->fresh()->usesTwoFactor());

        $this->actingAs($this->director)->delete(route('users.two_factor.reset', $cashier))->assertSessionHas('success');
        $this->assertFalse($cashier->fresh()->usesTwoFactor());
    }

    public function test_an_institution_can_require_it_from_everyone(): void
    {
        $this->actingAs($this->director)->post(route('settings.save'), ['require_two_factor' => '1'])->assertSessionHasNoErrors();

        $this->get(route('users.index'))->assertRedirect(route('users.profile'));
        $this->get(route('users.profile'))->assertOk();

        $this->turnOnTwoFactor($this->director);
        $this->actingAs($this->director->fresh())->get(route('users.index'))->assertOk();
    }

    public function test_a_disabled_user_is_signed_out_at_once(): void
    {
        $this->actingAs($this->director)->get(route('users.profile'))->assertOk();
        $this->director->update(['is_active' => false]);

        $this->actingAs($this->director->fresh())->get(route('users.profile'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_institution_never_uses_the_platforms_gateway_account(): void
    {
        config(['clickpesa.enabled' => true, 'clickpesa.client_id' => 'platform', 'clickpesa.api_key' => 'platform-key']);
        InstitutionSetting::setValue($this->institution->id, 'clickpesa_enabled', '1');
        $gateway = app(ClickpesaService::class);

        $this->assertFalse($gateway->isConfigured($this->institution->id));
        $this->assertTrue($gateway->isConfigured(GatewayPayments::PLATFORM));

        $this->actingAs($this->director)->post(route('settings.save'), ['clickpesa_enabled' => '1', 'clickpesa_client_id' => 'own', 'clickpesa_api_key' => 'own-key']);
        $this->assertSame('own-key', $gateway->config($this->institution->id)['api_key']);
        $this->get(route('settings.index'))->assertOk()->assertDontSee('own-key');
    }

    public function test_an_invoice_paid_by_phone_starts_the_plan(): void
    {
        $invoice = $this->invoice();
        $this->platformGateway('SUCCESS');

        $this->actingAs($this->director)->get(route('billing.index'))->assertOk()->assertSee('Pay by phone');
        $this->post(route('billing.invoice.pay', $invoice), ['phone' => '0712 345 678'])->assertSessionHasNoErrors()->assertSessionHas('info');
        $transaction = ClickpesaTransaction::sole();
        $this->assertSame('255712345678', $transaction->phone);
        $this->assertLessThanOrEqual(20, strlen($transaction->order_reference));
        $this->assertSame('Pending', $invoice->fresh()->status);

        // Anyone can call the webhook; what counts is the answer of the gateway.
        $this->postJson('/clickpesa/webhook', ['event' => 'PAYMENT RECEIVED', 'data' => ['orderReference' => $transaction->order_reference]])->assertOk();
        $this->postJson('/clickpesa/webhook', ['event' => 'PAYMENT RECEIVED', 'data' => ['orderReference' => $transaction->order_reference]])->assertOk();

        $this->assertSame('Paid', $invoice->fresh()->status);
        $subscription = $invoice->subscription()->first();
        $this->assertSame('Active', $subscription->status);
        $this->assertTrue($subscription->end_date->isSameDay(today()->addMonthNoOverflow()));
    }

    public function test_a_forged_message_does_not_pay_an_invoice(): void
    {
        $invoice = $this->invoice();
        $this->platformGateway('PROCESSING');
        config(['clickpesa.webhook_secret' => 'known']);
        $transaction = app(GatewayPayments::class)->requestInvoice($invoice, '0712345678', null);

        $this->postJson('/clickpesa/webhook', ['event' => 'PAYMENT RECEIVED', 'secret' => 'known', 'data' => ['orderReference' => $transaction->order_reference, 'status' => 'SUCCESS']])->assertOk();

        $this->assertSame('Pending', $invoice->fresh()->status);
        $this->assertSame('Processing', $transaction->fresh()->status);
    }

    public function test_too_little_money_does_not_pay_an_invoice(): void
    {
        $invoice = $this->invoice();
        $this->platformGateway('SUCCESS', 1000);
        $transaction = app(GatewayPayments::class)->requestInvoice($invoice, '0712345678', null);

        $this->assertFalse(app(GatewayPayments::class)->confirm($transaction)['processed']);
        $this->assertSame('Pending', $invoice->fresh()->status);
        $this->assertStringContainsString('less than the invoice', $transaction->fresh()->message);
    }

    public function test_a_second_request_waits_for_the_first(): void
    {
        $invoice = $this->invoice();
        $this->platformGateway('PROCESSING');
        $this->actingAs($this->director);

        $this->post(route('billing.invoice.pay', $invoice), ['phone' => '0712345678'])->assertSessionHasNoErrors();
        $this->post(route('billing.invoice.pay', $invoice), ['phone' => '0712345678'])->assertSessionHasErrors('phone');
        $this->assertSame(1, ClickpesaTransaction::count());

        $this->travel(5)->minutes();
        $this->post(route('billing.invoice.pay', $invoice), ['phone' => '0712345678'])->assertSessionHasNoErrors();
        $this->assertSame(2, ClickpesaTransaction::count());
    }

    public function test_a_payment_whose_message_was_lost_is_found_later(): void
    {
        $invoice = $this->invoice();
        $this->platformGateway('SUCCESS');
        app(GatewayPayments::class)->requestInvoice($invoice, '0712345678', null);

        $this->travel(5)->minutes();
        $this->artisan('payments:confirm')->assertSuccessful();

        $this->assertSame('Paid', $invoice->fresh()->status);
    }

    public function test_another_institution_cannot_touch_the_invoice(): void
    {
        $invoice = $this->invoice();
        $this->platformGateway('SUCCESS');
        $other = Institution::create(['name' => 'Other', 'code' => 'OTH', 'is_active' => true]);
        $director = $this->user('Director', 'other@live.test');
        $director->update(['institution_id' => $other->id]);

        $this->actingAs($director)->post(route('billing.invoice.pay', $invoice), ['phone' => '0712345678'])->assertNotFound();
        $this->post(route('billing.invoice.check', $invoice))->assertNotFound();
        $this->assertSame(0, ClickpesaTransaction::count());
    }

    public function test_a_fault_is_mailed_once_without_customer_details(): void
    {
        config(['saas.alerts_to' => 'owner@live.test', 'app.debug' => false]);
        config(['cache.stores.file.path' => sys_get_temp_dir().'/fedhadesk-alerts-'.uniqid()]);
        Cache::purge('file');
        $this->breaksOnPurpose = true;
        Route::get('/_broken', fn () => throw new \RuntimeException('insert Asha Juma 0712345678'));
        $mailer = Mail::getFacadeRoot()->mailer()->getSymfonyTransport();

        $page = $this->get('/_broken')->assertStatus(500)->assertSee('Something went wrong on our side')->assertDontSee('Asha');
        $this->get('/_broken')->assertStatus(500);

        $this->assertCount(1, $mailer->messages());
        $body = $mailer->messages()->first()->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('RuntimeException', $body);
        $this->assertStringNotContainsString('Asha', $body);
        $page->assertSee(ErrorAlert::reference());
    }

    public function test_error_pages_speak_plainly(): void
    {
        $this->get('/no-such-page')->assertNotFound()->assertSee('We could not find that')->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $this->actingAs($this->user('Cashier', 'till@live.test'))->get(route('users.index'))->assertForbidden()->assertSee('Ask your director');
    }

    public function test_a_live_server_is_set_up_without_sample_data(): void
    {
        $this->artisan('fedhadesk:install', ['--name' => 'Owner', '--email' => 'owner@live.test'])->assertSuccessful();
        $owner = User::where('email', 'owner@live.test')->sole();
        $this->assertTrue($owner->isSuperAdmin());
        $counts = fn () => [Plan::count(), Sector::count(), Ward::count(), User::count(), Client::withoutGlobalScopes()->count()];
        $before = $counts();
        $this->assertGreaterThan(3000, $before[2]);
        $this->assertSame(0, $before[4]);

        $this->artisan('fedhadesk:install')->assertSuccessful();
        $this->assertSame($before, $counts());
    }

    public function test_sample_data_is_refused_on_a_live_server(): void
    {
        $this->app['env'] = 'production';

        $this->expectExceptionMessage('fedhadesk:install');
        (new DatabaseSeeder)->run();
    }

    public function test_sample_data_comes_to_a_live_server_only_with_a_password_of_its_own(): void
    {
        $this->artisan('fedhadesk:install', ['--name' => 'Owner', '--email' => 'owner@example.com'])->assertSuccessful();
        $this->app['env'] = 'production';
        putenv('SAMPLE_PASSWORD=a-long-secret-of-ours');
        try {
            foreach ([DatabaseSeeder::class, StatutoryPayrollSeeder::class, ProvisioningRuleSeeder::class] as $seeder) {
                $this->artisan('db:seed', ['--class' => $seeder, '--force' => true])->assertSuccessful();
            }
        } finally {
            putenv('SAMPLE_PASSWORD');
        }

        $this->assertSame(['owner@example.com'], User::whereNull('institution_id')->pluck('email')->all());
        $director = User::where('email', 'site@kadefinance.co.tz')->sole();
        $this->assertTrue(Hash::check('a-long-secret-of-ours', $director->password));
        $this->assertSame('Skipped', app(SmsService::class)->send('+255712345001', 'Hello', $director->institution_id)->status);
        $this->assertSame(5, JournalEntry::withoutGlobalScopes()->where('institution_id', $director->institution_id)->where('reference_type', 'sample')->count());
    }
}
