<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_without_institution_can_open_app_store(): void
    {
        Institution::create(['name' => 'Primary MFI', 'code' => 'PRM', 'is_active' => true]);
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin',
            'email' => 'super@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->get(route('app.store.index'))
            ->assertOk()
            ->assertSee('Reports')
            ->assertSee('VICOBA')
            ->assertSee('Payroll')
            ->assertSee('Compliance');
    }

    public function test_super_admin_without_institution_can_open_billing(): void
    {
        Institution::create(['name' => 'Primary MFI', 'code' => 'PRM', 'is_active' => true]);
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin-bill',
            'email' => 'superbill@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        // Super admin manages all institutions: billing shows the platform notice,
        // NOT a single tenant's (Primary MFI) subscription details.
        $this->get(route('billing.index'))
            ->assertOk()
            ->assertSee('Plan')
            ->assertSee(route('saas.institutions'))
            ->assertSee('Plans and invoices belong to each institution');
    }

    public function test_vicoba_app_lists_all_its_modules(): void
    {
        $institution = Institution::create(['name' => 'VIC Store MFI', 'code' => 'VST', 'is_active' => true]);
        $user = User::create([
            'name' => 'Admin', 'username' => 'vic-store-admin',
            'email' => 'vicstore@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => $institution->id, 'account_type' => 'Admin', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->get(route('app.store.index'))
            ->assertOk()
            ->assertSee('VICOBA Groups')
            ->assertSee('Meeting Ledger')
            ->assertSee('Fund Ledger')
            ->assertSee('Social Fund Payout')
            ->assertSee('Fund Adjustments')
            ->assertSee('Share-Out / Cycle')
            ->assertSee('Cycle Report & PDF')
            ->assertSee('Member Passbook')
            ->assertSee('Share Certificate')
            ->assertSee('Group Settings');
    }

    public function test_super_admin_without_institution_can_open_vicoba_passbook(): void
    {
        $institution = Institution::create(['name' => 'Primary MFI', 'code' => 'PRM', 'is_active' => true]);
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin-vic',
            'email' => 'supervic@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $group = Group::create([
            'name' => 'SuperVIC', 'code' => 'VG-SV', 'description' => 'test',
            'institution_id' => $institution->id, 'is_vicoba' => true, 'is_active' => true,
            'vicoba_config' => ['share_value' => 1000, 'cycle_months' => 12],
        ]);
        $client = Client::create([
            'client_no' => 'CUS-SV-0001', 'first_name' => 'Mema', 'last_name' => 'One',
            'gender' => 'Female', 'phone' => '+255700000001',
            'institution_id' => $institution->id, 'is_active' => true,
        ]);
        $group->members()->attach($client->id, [
            'role' => 'Member', 'member_no' => 'MB-SV-01',
            'share_capital' => 2000, 'social_fund' => 100,
            'joined_at' => today(), 'institution_id' => $institution->id,
        ]);
        $pid = (int) $group->members()->withPivot('id')->first()->pivot->id;

        $this->get(route('vicoba.passbook', ['member' => $pid]))
            ->assertOk()
            ->assertSee('Primary MFI')
            ->assertSee('VICOBA Member Passbook');

        $this->get(route('vicoba.certificate', ['member' => $pid]))
            ->assertOk()
            ->assertSee('Primary MFI');
    }

    public function test_app_store_lists_all_sidebar_modules(): void
    {
        $institution = Institution::create(['name' => 'Store MFI', 'code' => 'STR', 'is_active' => true]);
        $user = User::create([
            'name' => 'Admin', 'username' => 'store-admin',
            'email' => 'store@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => $institution->id, 'account_type' => 'Admin', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->get(route('app.store.index'))
            ->assertOk()
            ->assertSee('MFI Core')
            ->assertSee('Borrowers') // mfi tagline
            ->assertSee('Reports')
            ->assertSee('Admin & Settings')
            ->assertSee('Accounting');
    }

    public function test_uninstalling_reports_hides_module_and_blocks_routes(): void
    {
        $institution = Institution::create(['name' => 'Gated MFI', 'code' => 'GAT', 'is_active' => true]);
        $user = User::create([
            'name' => 'Admin', 'username' => 'gated-admin',
            'email' => 'gated@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => $institution->id, 'account_type' => 'Admin', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->post(route('app.store.toggle', 'reports'), ['installed' => '0'])
            ->assertStatus(302);

        $this->assertFalse($institution->appInstalled('reports'));

        $this->get(route('reports.portfolio'))
            ->assertRedirect(route('app.store.index'));

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee(route('reports.portfolio'));
    }

    public function test_core_apps_cannot_be_uninstalled(): void
    {
        $institution = Institution::create(['name' => 'Core MFI', 'code' => 'COR', 'is_active' => true]);
        $user = User::create([
            'name' => 'Admin', 'username' => 'core-admin',
            'email' => 'core@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => $institution->id, 'account_type' => 'Admin', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->post(route('app.store.toggle', 'admin'), ['installed' => '0']);

        $this->assertTrue($institution->appInstalled('admin'));
        $this->assertTrue($institution->appInstalled('mfi'));
    }

    public function test_super_admin_can_open_saas_plans_and_app_catalogue(): void
    {
        Plan::create([
            'institution_id' => null, 'name' => 'Growth', 'code' => 'GROWTH',
            'monthly_price' => 50000, 'is_active' => true, 'features' => ['reports' => true],
        ]);
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin-saas',
            'email' => 'supersaas@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->get(route('saas.plans'))
            ->assertOk()
            ->assertSee('Growth')
            ->assertSee('Catalog');

        $this->get(route('saas.apps'))
            ->assertOk()
            ->assertSee('App Catalogue')
            ->assertSee('VICOBA')
            ->assertSee('Payroll');
    }

    public function test_super_admin_can_install_uninstall_apps_platform_wide(): void
    {
        $institution = Institution::create(['name' => 'Tenant MFI', 'code' => 'TEN', 'is_active' => true]);
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin-apps',
            'email' => 'superapps@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->post(route('saas.apps.toggle'), [
            'institution_id' => $institution->id, 'app_key' => 'reports', 'installed' => '1',
        ])->assertStatus(302)->assertSessionHas('success');
        $this->assertDatabaseHas('institution_apps', [
            'institution_id' => $institution->id, 'app_key' => 'reports', 'installed' => true,
        ]);

        $this->post(route('saas.apps.toggle'), [
            'institution_id' => $institution->id, 'app_key' => 'vicoba', 'installed' => '0',
        ])->assertStatus(302);
        $this->assertDatabaseHas('institution_apps', [
            'institution_id' => $institution->id, 'app_key' => 'vicoba', 'installed' => false,
        ]);
    }

    public function test_super_admin_can_create_a_catalog_plan(): void
    {
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin-plan',
            'email' => 'superplan@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        $this->post(route('saas.plans.store'), [
            'name' => 'Basic', 'code' => 'BASIC', 'monthly_price' => '25000',
            'annual_discount_pct' => '10', 'limit_clients_limit' => '0', 'feature_payroll' => '1',
        ])->assertRedirect(route('saas.plans'));

        $this->assertDatabaseHas('plans', ['name' => 'Basic', 'institution_id' => null]);
    }

    public function test_super_admin_hq_context_switches_tenant_scope(): void
    {
        Institution::create(['name' => 'Primary MFI', 'code' => 'PRM', 'is_active' => true]);
        $user = User::create([
            'name' => 'Super', 'username' => 'super-admin-hq',
            'email' => 'superhq@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => null, 'account_type' => 'Super', 'is_active' => true,
        ]);
        $this->actingAs($user);

        // Platform-wide: no tenant is bound.
        $this->get(route('app.store.index'))
            ->assertOk()
            ->assertSee('Apps are installed separately for each institution');

        // HQ picks a tenant to operate.
        $institution = Institution::first();
        $this->post(route('saas.context.set'), ['institution_id' => $institution->id])
            ->assertRedirect(route('home'));
        $this->assertSame($institution->id, session('hq_tenant_id'));

        // Now HQ operates that tenant: platform notice gone, tenant apps shown.
        $this->get(route('app.store.index'))
            ->assertOk()
            ->assertDontSee('Apps are installed separately for each institution')
            ->assertSee('installed');

        // Clearing context restores the platform-wide view.
        $this->post(route('saas.context.clear'))
            ->assertRedirect(route('home'));
        $this->assertFalse(session()->has('hq_tenant_id'));
    }
}
