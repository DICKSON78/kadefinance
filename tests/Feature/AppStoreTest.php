<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppStoreTest extends TestCase
{
    use RefreshDatabase;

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
            ->assertSee('Council Loans')
            ->assertSee('Meeting Ledger')
            ->assertSee('Fund Ledger')
            ->assertSee('Internal Control')
            ->assertSee('Share-Out / Cycle')
            ->assertSee('Cycle Report & PDF')
            ->assertSee('Member Passbook')
            ->assertSee('Share Certificate')
            ->assertSee('Group Settings');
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
}
