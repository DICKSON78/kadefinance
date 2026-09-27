<?php

namespace Tests\Feature;

use App\Mail\Auth\PasswordResetMail;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AccountLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function firstName(): User
    {
        return tap(User::create([
            'name' => 'Grace Mushi',
            'email' => 'grace@kisavings.co.tz',
            'password' => 'StrongPass1',
            'account_type' => 'Admin',
            'is_active' => true,
        ]), fn (User $u) => $u->roles()->attach(Role::firstOrCreate(['code' => 'admin'], ['name' => 'Admin', 'is_system' => true, 'is_active' => true])->id));
    }

    public function test_forgot_password_page_renders(): void
    {
        $this->get(route('password.request'))->assertOk()->assertSee('Forgot Password');
    }

    public function test_forgot_password_sends_reset_link_for_existing_user(): void
    {
        Mail::fake();
        $user = $this->firstName();

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo($user->email));
    }

    public function test_forgot_password_does_not_leak_whether_email_exists(): void
    {
        Mail::fake();

        $this->post(route('password.email'), ['email' => 'nobody@example.co.tz'])
            ->assertSessionHas('status');

        Mail::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'nobody@example.co.tz']);
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        Mail::fake();
        $user = $this->firstName();
        $token = 'reset-token-123';

        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $this->get(route('password.reset', ['token' => $token, 'email' => $user->email]))->assertOk()->assertSee('Choose a New Password');

        $this->post(route('password.store'), [
            'email' => $user->email,
            'token' => $token,
            'password' => 'NewStrongPass1',
            'password_confirmation' => 'NewStrongPass1',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewStrongPass1', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_password_reset_rejects_invalid_token(): void
    {
        $user = $this->firstName();

        $this->post(route('password.store'), [
            'email' => $user->email,
            'token' => 'wrong-token',
            'password' => 'NewStrongPass1',
            'password_confirmation' => 'NewStrongPass1',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('StrongPass1', $user->fresh()->password));
    }

    public function test_email_verification_route_verifies_user(): void
    {
        $user = $this->firstName();
        $this->assertNull($user->email_verified_at);

        $url = URL::signedRoute('verification.verify', ['user' => $user->id, 'hash' => sha1($user->email)]);

        $this->get($url)->assertRedirect(route('login'));

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_email_verification_rejects_bad_hash(): void
    {
        $user = $this->firstName();

        $url = URL::signedRoute('verification.verify', ['user' => $user->id, 'hash' => sha1('other@example.com')]);

        $this->get($url)->assertStatus(403);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_dashboard_shows_trial_banner_for_active_trial(): void
    {
        $institution = Institution::create(['name' => 'Chama Savings', 'code' => 'CHS', 'is_active' => true]);
        $plan = Plan::create(['code' => 'TRIAL', 'name' => 'Trial', 'monthly_price' => 0, 'features' => [], 'is_active' => true]);
        Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $plan->id,
            'start_date' => today(),
            'trial_ends_at' => today()->addDays(5),
            'status' => 'Trial',
            'price_per_month' => 0,
        ]);

        $user = User::create([
            'name' => 'Trial Admin', 'email' => 'trial@chama.co.tz', 'password' => 'StrongPass1',
            'account_type' => 'Admin', 'institution_id' => $institution->id, 'is_active' => true,
        ]);

        $this->actingAs($user);
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Enjoy KADEFinance free for')
            ->assertSee('Choose a Plan');
    }

    public function test_terms_and_privacy_pages_render(): void
    {
        $this->get(route('terms'))->assertOk()->assertSee('Terms of Service');
        $this->get(route('privacy'))->assertOk()->assertSee('Privacy Policy');
    }
}