<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Institution;
use App\Models\LoanRepayment;
use App\Models\PayeBand;
use App\Models\PayrollPayhead;
use App\Support\AppSetup;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AppNavigationTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    /** @return array<string, array{string, list<string>}> */
    public static function roles(): array
    {
        return [
            'director' => ['Director', ['mfi', 'outreach', 'savings', 'insurance', 'accounting', 'vicoba', 'payroll', 'hr', 'compliance', 'reports', 'credit', 'admin']],
            'loan officer' => ['Loan Officer', ['mfi', 'outreach', 'savings', 'insurance', 'reports', 'credit']],
            'cashier' => ['Cashier', ['mfi', 'savings', 'reports', 'accounting']],
            'accountant' => ['Accountant', ['mfi', 'outreach', 'savings', 'insurance', 'accounting', 'payroll', 'hr', 'compliance', 'reports', 'admin']],
        ];
    }

    /** @param  list<string>  $expected */
    #[DataProvider('roles')]
    public function test_launcher_offers_only_apps_the_role_can_open(string $role, array $expected): void
    {
        $this->actingAs($this->createStaff($this->createInstitution(), $role));

        $apps = $this->get(route('home'))->assertOk()->viewData('apps');

        $this->assertEqualsCanonicalizing($expected, array_keys($apps));
        foreach ($apps as $app) {
            foreach ($app['entries'] as $entry) {
                $this->get(route($entry['route']))->assertOk();
            }
        }
    }

    public function test_every_menu_entry_points_to_an_existing_route(): void
    {
        foreach (config('apps') as $key => $app) {
            foreach ($app['menu'] ?? [] as $entry) {
                $this->assertTrue(Route::has($entry['route']), "{$key}: {$entry['route']}");
            }
        }
    }

    public function test_uninstalled_savings_leaves_the_launcher_and_blocks_its_pages(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Director'))
            ->post(route('app.store.toggle', 'savings'), ['installed' => '0'])->assertSessionHas('success');
        Tenant::clear();

        $this->assertArrayNotHasKey('savings', $this->get(route('home'))->viewData('apps'));
        $this->get(route('savings.index'))->assertRedirect(route('app.store.index'));

        Tenant::clear();
        $this->actingAs($this->createStaff($institution, 'Cashier'))->get(route('savings.index'))->assertForbidden();
    }

    public function test_platform_owner_chooses_a_tenant_before_changing_its_records(): void
    {
        $institution = $this->createInstitution();
        $client = ['first_name' => 'Asha', 'last_name' => 'Juma', 'gender' => 'Female', 'phone' => '0712000111'];
        $this->actingAs($this->createStaff(null, 'Super'));

        $this->post(route('clients.store'), $client)->assertSessionHas('error');
        $this->assertSame(0, Client::withoutGlobalScopes()->count());

        $this->post(route('saas.context.set'), ['institution_id' => $institution->id])->assertRedirect(route('home'));
        $this->post(route('clients.store'), $client)->assertSessionHasNoErrors();
        $this->assertSame($institution->id, Client::withoutGlobalScopes()->sole()->institution_id);
    }

    public function test_app_setup_can_run_again_without_duplicates(): void
    {
        $institution = Institution::create(['name' => 'New', 'code' => 'NEW', 'is_active' => true]);

        AppSetup::run($institution);
        AppSetup::run($institution);

        $this->assertSame(count(AppSetup::PAYHEADS), PayrollPayhead::withoutGlobalScopes()->where('institution_id', $institution->id)->count());
        $this->assertSame(count(AppSetup::PAYE_BANDS), PayeBand::withoutGlobalScopes()->where('institution_id', $institution->id)->count());
    }

    public function test_dashboard_counts_real_collections_and_late_loans(): void
    {
        $institution = $this->createInstitution();
        $loan = $this->createDisbursedLoan($institution);
        $loan->schedules()->first()->update(['due_date' => today()->subDays(40)]);
        $this->createDisbursedLoan($this->createInstitution('OTH'));

        $payment = fn (string $no, array $extra) => LoanRepayment::create([
            'loan_id' => $loan->id, 'payment_no' => $no, 'payment_date' => today(), 'amount' => 50000,
            'principal' => 0, 'interest' => 0, 'fees' => 0, 'penalty' => 0, 'payment_method' => 'Cash', ...$extra,
        ]);
        $payment('P1', []);
        $payment('P2', ['reversed_at' => now()]);
        $payment('P3', ['payment_date' => today()->addMonthsNoOverflow(2)]);

        $this->actingAs($this->createStaff($institution, 'Director'))->get(route('loans.overview'))
            ->assertOk()
            ->assertViewHas('collectionsThisMonth', 50000.0)
            ->assertViewHas('totalActiveLoans', 1)
            ->assertViewHas('portfolioOutstanding', 300000.0)
            ->assertViewHas('arrears', fn (array $arrears) => $arrears['31-60'] === 300000.0 && array_sum($arrears) === 300000.0)
            ->assertViewHas('monthlyCollections', fn ($months) => $months->count() === 6);
    }
}
