<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\LoginController;
use App\Models\Institution;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WorkAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Signing in with Google or Microsoft. */
class WorkAccountTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $user;

    /** @var array<string, mixed> What the provider says next. */
    private array $claims = [];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(fn () => Http::response(['id_token' => 'x.'.rtrim(strtr(base64_encode((string) json_encode($this->claims)), '+/', '-_'), '=').'.x']));
        foreach (['google', 'microsoft'] as $provider) {
            SystemSetting::setValue("{$provider}_client_id", "{$provider}-id");
            SystemSetting::setValue("{$provider}_client_secret", 'hush');
        }
        $this->institution = $this->createInstitution();
        $this->user = $this->createStaff($this->institution, 'Director');
        $this->user->update(['password' => Hash::make('Mlima-Mrefu-9')]);
    }

    /** Comes back from the provider after a visit that started at $address. */
    private function comeBack(string $address, string $provider = 'google', array $claims = [], array $query = []): TestResponse
    {
        parse_str((string) parse_url($address, PHP_URL_QUERY), $sent);
        $this->claims = [...['iss' => 'https://accounts.google.com', 'aud' => 'google-id', 'exp' => now()->addHour()->timestamp, 'nonce' => $sent['nonce'], 'sub' => 'person-1', 'email' => 'asha@work.example'], ...$claims];

        return $this->get(route('login.with.back', [$provider, 'code' => 'abc', 'state' => $sent['state'], ...$query]));
    }

    private function visit(string $provider = 'google'): string
    {
        return (string) $this->get(route('login.with', $provider))->assertRedirect()->headers->get('Location');
    }

    private function connect(array $claims = []): TestResponse
    {
        $page = $this->actingAs($this->user)->post(route('users.work_accounts.start', 'google'), ['password' => 'Mlima-Mrefu-9'])->assertOk();

        return $this->comeBack($page->viewData('address'), claims: $claims);
    }

    private function signOut(): void
    {
        $this->app['auth']->forgetGuards();
        $this->flushSession();
    }

    public function test_an_account_is_connected_with_the_password_and_then_signs_in(): void
    {
        $this->connect()->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('work_accounts', ['user_id' => $this->user->id, 'provider' => 'google', 'subject' => 'person-1']);

        $this->signOut();
        $this->comeBack($this->visit())->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->user);
        $this->assertNotNull(WorkAccount::sole()->last_used_at);
        Http::assertSent(fn ($request) => $request->url() === 'https://oauth2.googleapis.com/token' && filled($request['code_verifier']) && $request['client_secret'] === 'hush');
    }

    public function test_an_account_nobody_connected_does_not_sign_in_even_with_the_same_email(): void
    {
        $this->comeBack($this->visit(), claims: ['email' => $this->user->email, 'email_verified' => true])->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function wrongAnswers(): array
    {
        return ['for another program' => [['aud' => 'somebody-else']], 'from another issuer' => [['iss' => 'https://evil.example']], 'too old' => [['exp' => 1000]], 'of another visit' => [['nonce' => 'other']], 'without a person' => [['sub' => '']]];
    }

    /** @param  array<string, mixed>  $claims */
    #[DataProvider('wrongAnswers')]
    public function test_an_answer_that_is_not_for_us_is_refused(array $claims): void
    {
        $this->user->workAccounts()->create(['provider' => 'google', 'subject' => 'person-1']);

        $this->comeBack($this->visit(), claims: $claims)->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_a_visit_started_elsewhere_or_used_before_is_refused(): void
    {
        $this->user->workAccounts()->create(['provider' => 'google', 'subject' => 'person-1']);
        $address = $this->visit();
        $this->comeBack($address, query: ['state' => 'guessed'])->assertSessionHasErrors('email');
        // The right state comes too late: the visit was thrown away.
        $this->comeBack($address)->assertSessionHasErrors('email');
        Http::assertNothingSent();
        $this->assertGuest();
    }

    public function test_microsoft_is_known_by_its_tenant(): void
    {
        $this->user->workAccounts()->create(['provider' => 'microsoft', 'subject' => 'person-1']);
        $claims = ['aud' => 'microsoft-id', 'tid' => 'tenant-1'];

        $this->comeBack($this->visit('microsoft'), 'microsoft', [...$claims, 'iss' => 'https://login.microsoftonline.com/tenant-2/v2.0'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->comeBack($this->visit('microsoft'), 'microsoft', [...$claims, 'iss' => 'https://login.microsoftonline.com/tenant-1/v2.0'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($this->user);
    }

    public function test_the_code_from_the_phone_is_still_asked_for_and_a_disabled_person_stays_out(): void
    {
        $this->user->workAccounts()->create(['provider' => 'google', 'subject' => 'person-1']);
        $this->user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_secret' => 'ABC'])->save();
        $this->comeBack($this->visit())->assertRedirect(route('login.code'))->assertSessionHas(LoginController::WAITING);
        $this->assertGuest();

        $this->user->update(['is_active' => false]);
        $this->comeBack($this->visit())->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_connecting_needs_the_password_and_an_account_nobody_else_uses(): void
    {
        $this->actingAs($this->user)->post(route('users.work_accounts.start', 'google'), ['password' => 'wrong'])->assertSessionHasErrorsIn('workAccount', 'password');
        $this->createStaff($this->institution, 'Cashier')->workAccounts()->create(['provider' => 'google', 'subject' => 'person-1']);

        $this->connect()->assertSessionHas('error');
        $this->assertSame(0, $this->user->workAccounts()->count());
    }

    public function test_it_is_disconnected_and_a_password_reset_disconnects_it_too(): void
    {
        $this->user->workAccounts()->create(['provider' => 'google', 'subject' => 'person-1']);
        $this->actingAs($this->user)->delete(route('users.work_accounts.destroy', 'google'), ['password' => 'Mlima-Mrefu-9'])->assertSessionHas('success');
        $this->assertSame(0, WorkAccount::count());

        $this->user->workAccounts()->create(['provider' => 'google', 'subject' => 'person-1']);
        DB::table('password_reset_tokens')->insert(['email' => $this->user->email, 'token' => Hash::make('token'), 'created_at' => now()]);
        $this->signOut();
        $this->post(route('password.store'), ['email' => $this->user->email, 'token' => 'token', 'password' => 'Bahari-Kubwa-7', 'password_confirmation' => 'Bahari-Kubwa-7'])->assertRedirect(route('login'));
        $this->assertSame(0, WorkAccount::count());
    }

    public function test_without_keys_nothing_is_offered(): void
    {
        $this->get(route('login'))->assertSee('Sign in with Google');
        SystemSetting::query()->delete();
        $this->get(route('login'))->assertDontSee('Sign in with Google');
        $this->get(route('login.with', 'google'))->assertNotFound();
    }
}
