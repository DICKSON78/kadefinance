<?php

namespace Tests\Feature;

use App\Models\ClickpesaTransaction;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaasConsoleTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $role = Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super Admin', 'code' => 'super_admin', 'is_system' => true, 'is_active' => true]);
        $user = User::create([
            'name' => 'Platform Owner', 'username' => 'owner', 'email' => 'owner@kadefinance.co.tz',
            'password' => bcrypt('password'), 'account_type' => 'Admin', 'is_active' => true,
        ]);
        $user->roles()->attach($role->id);

        return $user;
    }

    private function regularAdmin(): User
    {
        return User::create([
            'name' => 'Branch Admin', 'username' => 'branch-admin', 'email' => 'branch@test.co.tz',
            'password' => bcrypt('password'), 'account_type' => 'Admin', 'is_active' => true,
        ]);
    }

    private function institution(): Institution
    {
        return Institution::create(['name' => 'Tenant MFI', 'code' => 'TNT', 'is_active' => true]);
    }

    public function test_super_admin_can_access_saas_console(): void
    {
        $this->actingAs($this->superAdmin());
        $institution = $this->institution();

        ClickpesaTransaction::create([
            'institution_id' => $institution->id,
            'order_reference' => 'SAASC000001',
            'amount' => 1200000,
            'currency' => 'TZS',
            'status' => 'Success',
            'paid_at' => now(),
        ]);

        $this->get(route('saas.dashboard'))->assertOk();
        $this->get(route('saas.institutions'))->assertOk()->assertSee('Tenant MFI');
        $this->get(route('saas.payments'))->assertOk()->assertSee('SAASC000001');
        $this->get(route('saas.institution.show', $institution))->assertOk()->assertSee('Tenant MFI');
    }

    public function test_non_super_admin_is_forbidden_from_saas_console(): void
    {
        $this->actingAs($this->regularAdmin());

        $this->get(route('saas.dashboard'))->assertForbidden();
        $this->get(route('saas.institutions'))->assertForbidden();
        $this->get(route('saas.payments'))->assertForbidden();
    }

    public function test_gateway_settings_saved_per_institution(): void
    {
        $admin = $this->superAdmin();
        $this->actingAs($admin);
        $institution = $this->institution();

        $response = $this->post(route('saas.institution.gateway', $institution), [
            'clickpesa_enabled' => '1',
            'clickpesa_client_id' => 'tenant-client-id',
            'clickpesa_api_key' => 'tenant-api-key',
            'clickpesa_webhook_secret' => 'tenant-secret',
        ]);

        $response->assertSessionHasNoErrors();
        $this->assertSame('1', InstitutionSetting::getValue($institution->id, 'clickpesa_enabled'));
        $this->assertSame('tenant-client-id', InstitutionSetting::getValue($institution->id, 'clickpesa_client_id'));
        $this->assertSame('tenant-api-key', InstitutionSetting::getValue($institution->id, 'clickpesa_api_key'));
        $this->assertSame('tenant-secret', InstitutionSetting::getValue($institution->id, 'clickpesa_webhook_secret'));
    }
}
