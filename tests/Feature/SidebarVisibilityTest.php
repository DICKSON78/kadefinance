<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private function institution(): Institution
    {
        return Institution::create(['name' => 'Visibility MFI', 'code' => 'VIS1', 'is_active' => true]);
    }

    private function user(Institution $institution, string $accountType): User
    {
        return User::create([
            'name' => 'Tester', 'username' => strtolower($accountType),
            'email' => $accountType.'@test.co.tz', 'password' => bcrypt('password'),
            'institution_id' => $institution->id, 'account_type' => $accountType, 'is_active' => true,
        ]);
    }

    private function assignRole(User $user, string $code): void
    {
        $role = Role::firstOrCreate(['code' => $code], ['name' => $code, 'is_system' => true, 'is_active' => true]);
        $user->roles()->sync([$role->id]);
    }

    public function test_cashier_sees_only_lending_and_reports_modules(): void
    {
        $user = $this->user($this->institution(), 'Cashier');
        $this->assignRole($user, 'cashier');
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('loans.index'))
            ->assertSee(route('savings.index'))
            ->assertDontSee('"'.route('accounting.overview').'"', false)
            ->assertDontSee('"'.route('payroll.overview').'"', false)
            ->assertDontSee('"'.route('compliance.overview').'"', false)
            ->assertDontSee('"'.route('admin.overview').'"', false);
    }

    public function test_director_sees_finance_admin_and_compliance_modules(): void
    {
        $user = $this->user($this->institution(), 'Director');
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('"'.route('accounting.overview').'"', false)
            ->assertSee('"'.route('payroll.overview').'"', false)
            ->assertSee('"'.route('compliance.overview').'"', false)
            ->assertSee('"'.route('admin.overview').'"', false);
    }

    public function test_accountant_sees_only_finance_modules(): void
    {
        $user = $this->user($this->institution(), 'Accountant');
        $this->assignRole($user, 'accountant');
        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('"'.route('accounting.overview').'"', false)
            ->assertSee('"'.route('payroll.overview').'"', false)
            ->assertSee('"'.route('compliance.overview').'"', false)
            ->assertDontSee('href="'.route('savings.index').'"', false)
            ->assertDontSee('"'.route('admin.overview').'"', false);
    }

    public function test_director_sees_vicoba_in_sidebar(): void
    {
        $inst = $this->institution();
        $user = $this->user($inst, 'Director');
        $this->actingAs($user);

        $group = Group::create([
            'name' => 'Umoja Mwangaza', 'code' => 'VG-001', 'is_vicoba' => true,
            'institution_id' => $inst->id,
        ]);

        $this->get(route('vicoba.index'))
            ->assertOk()
            ->assertSee(route('vicoba.index'))
            ->assertSee('module-tabs')
            ->assertDontSee('Social Fund Payout')
            ->assertDontSee('Fund Adjustments');

        $this->get(route('vicoba.show', ['group' => $group->id]))
            ->assertOk()
            ->assertSee('module-tabs');
    }

    public function test_vicoba_submodules_render_as_tabs_on_group_pages(): void
    {
        $inst = $this->institution();
        $user = $this->user($inst, 'Director');
        $this->actingAs($user);

        $group = Group::create([
            'name' => 'Umoja Mwangaza', 'code' => 'VG-001', 'is_vicoba' => true,
            'institution_id' => $inst->id,
        ]);

        $this->get(route('vicoba.show', ['group' => $group->id]))
            ->assertOk()
            ->assertSee('module-tabs')
            ->assertSee(route('vicoba.council.index'))
            ->assertSee('Dashboard')
            ->assertSee('Meeting Ledger')
            ->assertSee('Fund Ledger')
            ->assertSee('Share-Out')
            ->assertSee('Cycle Report')
            ->assertSee('Settings')
            ->assertSee(route('vicoba.meeting.create', ['group' => $group->id]))
            ->assertSee(route('vicoba.shareout', ['group' => $group->id]))
            ->assertSee(route('vicoba.reports', ['group' => $group->id]))
            ->assertSee(route('vicoba.edit', ['group' => $group->id]));
    }

    public function test_module_tabs_render_on_loans_subpage(): void
    {
        $user = $this->user($this->institution(), 'Loan Officer');
        $this->assignRole($user, 'loan_officer');
        $this->actingAs($user);

        $this->get(route('loans.pending'))
            ->assertOk()
            ->assertSee('module-tabs')
            ->assertSee(route('loans.applications'))
            ->assertSee(route('loans.repayments'));
    }

    public function test_module_tabs_render_on_compliance_bot_page(): void
    {
        $user = $this->user($this->institution(), 'Director');
        $this->actingAs($user);

        $this->get(route('compliance.bot.index'))
            ->assertOk()
            ->assertSee('module-tabs')
            ->assertSee('MSP2 Returns')
            ->assertSee(route('compliance.ctr'));
    }

    public function test_the_hr_menu_leads_to_payroll_only_while_payroll_is_installed(): void
    {
        $institution = $this->institution();
        $this->actingAs($this->user($institution, 'Director'));
        $link = '"'.route('payroll.index').'"';

        $this->get(route('hr.index'))->assertOk()->assertSee($link, false);

        $institution->toggleApp('payroll', false);
        $this->get(route('hr.index'))->assertOk()->assertDontSee($link, false);
    }

    public function test_every_menu_has_headings_and_only_its_overview_stands_without_one(): void
    {
        foreach (config('apps') as $key => $app) {
            $bare = collect($app['menu'])->reject(fn (array $item) => isset($item['section']) || isset($item['scope']) || isset($item['action']));
            $this->assertSame(['Overview'], $bare->pluck('label')->all(), $key);
        }
    }
}
