<?php

namespace Tests\Feature;

use App\Models\BillingInvoice;
use App\Models\Institution;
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

        BillingInvoice::create(['institution_id' => $institution->id, 'invoice_no' => 'FD-000001', 'billing_period' => '2027-01', 'amount' => 50000, 'status' => 'Pending', 'issued_at' => today(), 'due_date' => today()->addDays(7)]);

        $this->get(route('saas.dashboard'))->assertOk();
        $this->get(route('saas.institutions'))->assertOk()->assertSee('Tenant MFI');
        $this->get(route('saas.payments'))->assertOk()->assertSee('FD-000001');
        $this->get(route('saas.institutions.show', $institution))->assertOk()->assertSee('Tenant MFI');
    }

    public function test_non_super_admin_is_forbidden_from_saas_console(): void
    {
        $this->actingAs($this->regularAdmin());

        $this->get(route('saas.dashboard'))->assertForbidden();
        $this->get(route('saas.institutions'))->assertForbidden();
        $this->get(route('saas.payments'))->assertForbidden();
    }
}
