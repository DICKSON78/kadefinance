<?php

namespace Tests\Feature;

use App\Mail\Auth\WelcomeEmail;
use App\Models\District;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Region;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\RegistrationOptionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RegistrationOptionSeeder::class);
    }

    protected function validPayload(array $overrides = []): array
    {
        $region = Region::firstOrCreate(['name' => 'Kilimanjaro'], ['name' => 'Kilimanjaro']);
        $district = District::firstOrCreate(
            ['name' => 'Moshi Municipal', 'region_id' => $region->id],
            ['name' => 'Moshi Municipal', 'region_id' => $region->id]
        );

        return array_merge([
            'institution_name' => 'Kilimanjaro Savings',
            'institution_type' => 'Tier 3',
            'institution_phone' => '+255 712 345 678',
            'institution_email' => 'info@kisavings.co.tz',
            'institution_address' => 'Moshi, Tanzania',
            'region_id' => $region->id,
            'district_id' => $district->id,
            'tin_no' => '123-456-789',
            'bot_license_no' => 'MFI-000123',
            'bot_supervision' => 'Deposit-taking',
            'bot_registration_date' => '2020-05-11',
            'branch_name' => 'Head Office',
            'branch_address' => 'Boma Road, Moshi',
            'branch_phone' => '+255 712 345 679',
            'branch_email' => 'hq@kisavings.co.tz',
            'branches' => [
                ['name' => 'Mwika Branch', 'address' => 'Mwika, Moshi', 'phone' => '+255 713 111 222'],
            ],
            'name' => 'Grace Mushi',
            'username' => 'gmushi',
            'email' => 'grace@kisavings.co.tz',
            'phone' => '+255 700 000 000',
            'password' => 'StrongPass1',
            'password_confirmation' => 'StrongPass1',
        ], $overrides);
    }

    public function test_guest_can_view_registration_page(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('5 days free');
    }

    public function test_registration_creates_institution_user_and_five_day_trial(): void
    {
        Mail::fake();

        $response = $this->post(route('register.post'), $this->validPayload());

        $response->assertRedirect(route('home'));
        $this->assertAuthenticated();

        $user = User::where('email', 'grace@kisavings.co.tz')->first();
        $this->assertNotNull($user);
        $this->assertSame('Director', $user->account_type);
        $this->assertTrue((bool) $user->is_active);
        $this->assertSame('gmushi', $user->username);
        $this->assertTrue($user->hasRole('director'));

        $institution = Institution::where('code', 'KIL')->first();
        $this->assertNotNull($institution);
        $this->assertSame('Kilimanjaro Savings', $institution->name);
        $this->assertSame('Tier 3', $institution->mfi_tier);
        $this->assertSame($institution->id, $user->institution_id);
        $this->assertNotNull($institution->region_id);
        $this->assertNotNull($institution->district_id);
        $this->assertSame('123-456-789', $institution->tin_no);
        $this->assertSame('MFI-000123', $institution->bot_license_no);
        $this->assertTrue((bool) $institution->onboarding_complete);

        $this->assertSame(2, $institution->branches()->count());
        $headOffice = $institution->branches()->where('name', 'Head Office')->first();
        $this->assertNotNull($headOffice);
        $this->assertSame('Boma Road, Moshi', $headOffice->address);
        $branch = $institution->branches()->where('name', 'Mwika Branch')->first();
        $this->assertNotNull($branch);
        $this->assertSame('Mwika, Moshi', $branch->address);
        $this->assertNotSame($headOffice->code, $branch->code);
        $this->assertMatchesRegularExpression('/^[A-Z]{3}/', $headOffice->code);

        $subscription = Subscription::where('institution_id', $institution->id)->first();
        $this->assertNotNull($subscription);
        $this->assertSame('Trial', $subscription->status);
        $this->assertSame(0.0, (float) $subscription->price_per_month);
        $this->assertEquals(now()->addDays(5)->toDateString(), $subscription->trial_ends_at->toDateString());

        Mail::assertSent(WelcomeEmail::class, function (WelcomeEmail $mail) use ($user) {
            return $mail->hasTo($user->email) && $mail->institution->id === $user->institution_id;
        });
    }

    public function test_registration_rejects_duplicate_admin_email(): void
    {
        User::create([
            'name' => 'Existing', 'email' => 'grace@kisavings.co.tz',
            'password' => 'StrongPass1', 'account_type' => 'Admin', 'is_active' => true,
        ]);

        $response = $this->post(route('register.post'), $this->validPayload());
        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_registration_requires_strong_password(): void
    {
        $payload = $this->validPayload(['password' => 'weakpass', 'password_confirmation' => 'weakpass']);
        $response = $this->post(route('register.post'), $payload);
        $response->assertSessionHasErrors('password');
        $this->assertGuest();
    }

    public function test_expired_trial_redirects_to_billing_but_billing_stays_accessible(): void
    {
        $institution = Institution::create(['name' => 'Expired MFI', 'code' => 'EXP', 'is_active' => true]);
        $plan = Plan::create(['code' => 'TRIAL', 'name' => 'Trial', 'monthly_price' => 0, 'features' => [], 'is_active' => true]);
        Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $plan->id,
            'start_date' => today()->subDays(10),
            'trial_ends_at' => today()->subDays(5),
            'status' => 'Trial',
            'price_per_month' => 0,
        ]);

        $user = User::create([
            'name' => 'Tenant Admin', 'email' => 'admin@expired.co.tz',
            'password' => 'StrongPass1', 'account_type' => 'Admin',
            'institution_id' => $institution->id, 'is_active' => true,
        ]);

        $this->actingAs($user);
        $this->get(route('dashboard'))->assertRedirect(route('billing.index'));
        $this->get(route('billing.index'))->assertOk();
    }

    public function test_platform_owner_bypasses_trial_expiry(): void
    {
        $institution = Institution::create(['name' => 'Expired MFI', 'code' => 'EXP', 'is_active' => true]);
        $plan = Plan::create(['code' => 'TRIAL', 'name' => 'Trial', 'monthly_price' => 0, 'features' => [], 'is_active' => true]);
        $subscription = Subscription::create([
            'institution_id' => $institution->id,
            'plan_id' => $plan->id,
            'start_date' => today()->subDays(10),
            'trial_ends_at' => today()->subDays(5),
            'status' => 'Trial',
            'price_per_month' => 0,
        ]);

        $role = Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super Admin', 'code' => 'super_admin', 'is_system' => true, 'is_active' => true]);
        $user = User::create([
            'name' => 'Owner', 'email' => 'owner@platform.co.tz', 'password' => 'StrongPass1',
            'account_type' => 'Admin', 'institution_id' => $institution->id, 'is_active' => true,
        ]);
        $user->roles()->attach($role->id);

        $this->actingAs($user);
        $this->get(route('app.store.index'))->assertOk();
    }
}
