<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private const TRAP = '<img src=x onerror=alert(1)>';

    public function test_a_name_typed_by_a_stranger_never_becomes_code_on_a_staff_page(): void
    {
        $institution = $this->createInstitution();
        $lead = Lead::create(['institution_id' => $institution->id, 'first_name' => self::TRAP, 'last_name' => 'O\'Neil', 'phone' => '0713000111', 'source' => 'Web', 'status' => 'New']);

        $this->actingAs($this->createStaff($institution, 'Director'))->get(route('leads.show', $lead))->assertOk()
            ->assertDontSee(self::TRAP, false)->assertSee(e(self::TRAP), false)->assertDontSee('&amp;lt;', false)->assertDontSee('&amp;#039;', false);
    }

    public function test_the_name_of_an_institution_never_becomes_code_for_the_platform_owner(): void
    {
        $institution = Institution::create(['name' => self::TRAP, 'code' => 'BAD', 'is_active' => true]);

        $this->actingAs($this->createStaff(null, 'Super'))->get(route('saas.institutions.show', $institution))->assertOk()
            ->assertDontSee(self::TRAP, false)->assertSee(e(self::TRAP), false);
    }

    public function test_pages_carry_the_browser_rules_and_signed_in_pages_are_not_kept(): void
    {
        $open = $this->get(route('login'))->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('Cross-Origin-Opener-Policy', 'same-origin')->assertHeaderMissing('X-Powered-By');
        $rules = (string) $open->headers->get('Content-Security-Policy');
        foreach (["object-src 'none'", "base-uri 'self'", "form-action 'self'", "frame-ancestors 'self'", "connect-src 'self'"] as $rule) {
            $this->assertStringContainsString($rule, $rules);
        }
        // Everything can be uploaded to this address, so only the two packages in use are named.
        $this->assertDoesNotMatchRegularExpression('#cdn\.jsdelivr\.net(/npm)?/?[ ;]#', $rules);

        $kept = (string) $this->actingAs($this->createStaff($this->createInstitution(), 'Director'))->get(route('home'))->assertOk()->headers->get('Cache-Control');
        $this->assertStringContainsString('no-store', $kept);
    }

    public function test_one_address_cannot_try_many_accounts_or_one_account_many_times(): void
    {
        foreach (range(1, 5) as $try) {
            $this->post(route('login.post'), ['email' => 'asha@example.test', 'password' => 'wrong'.$try])->assertRedirect();
        }
        $this->post(route('login.post'), ['email' => 'ASHA@example.test ', 'password' => 'wrong'])->assertTooManyRequests();
        // The same account from another place is still open to its owner.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])->post(route('login.post'), ['email' => 'asha@example.test', 'password' => 'wrong'])->assertRedirect();

        foreach (range(1, 25) as $try) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->post(route('login.post'), ['email' => "staff{$try}@example.test", 'password' => 'wrong']);
        }
        $this->post(route('login.post'), ['email' => 'staff99@example.test', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_registering_and_asking_for_a_new_password_are_slowed_down(): void
    {
        Mail::fake();
        foreach (range(1, 6) as $try) {
            $this->post(route('register.post'), [])->assertRedirect();
        }
        $this->post(route('register.post'), [])->assertTooManyRequests();

        foreach (range(1, 5) as $try) {
            $this->post(route('password.email'), ['email' => 'asha@example.test'])->assertSessionHas('status');
        }
        $this->post(route('password.email'), ['email' => 'asha@example.test'])->assertTooManyRequests();
    }

    #[DataProvider('weakPasswords')]
    public function test_a_password_that_is_easily_guessed_is_refused(string $password): void
    {
        $user = $this->createStaff($this->createInstitution(), 'Director');
        $user->update(['name' => 'Emmanuella Mushi']);

        $this->actingAs($user)->post(route('users.password'), ['old_password' => 'password', 'new_password' => $password, 'new_password_confirmation' => $password])->assertSessionHasErrors('new_password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    /** @return array<string, list<string>> */
    public static function weakPasswords(): array
    {
        return ['a well-known word' => ['Password123'], 'the same with signs' => ['P@ssw0rd2026'], 'a town' => ['Tanzania2026'], 'too short' => ['Kx7pQm2'], 'own name' => ['Emmanuella1'], 'no number' => ['KikombeChaChai'], 'few letters' => ['Aa1Aa1Aa1Aa1']];
    }

    public function test_a_new_password_ends_the_other_sessions_of_the_user(): void
    {
        $user = $this->createStaff($this->createInstitution(), 'Director');
        $this->actingAs($user)->get(route('home'))->assertOk();

        // Changed somewhere else, by a reset link or by a colleague.
        User::whereKey($user->id)->update(['password' => bcrypt('Another-Secret-88')]);
        $this->app['auth']->forgetGuards();

        $this->withSession([])->get(route('home'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_a_user_who_changes_the_password_stays_signed_in_here(): void
    {
        $user = $this->createStaff($this->createInstitution(), 'Director');
        $this->actingAs($user)->get(route('home'))->assertOk();

        $this->post(route('users.password'), ['old_password' => 'password', 'new_password' => 'Ndizi-Mbivu-88', 'new_password_confirmation' => 'Ndizi-Mbivu-88'])->assertSessionHasNoErrors();

        $this->get(route('home'))->assertOk();
    }
}
