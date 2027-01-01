<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\LoanRepayment;
use App\Models\PayeBand;
use App\Models\PayrollPayhead;
use App\Support\AppSetup;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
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
            'director' => ['Director', ['meetings', 'files', 'mfi', 'outreach', 'savings', 'insurance', 'accounting', 'vicoba', 'payroll', 'hr', 'compliance', 'reports', 'credit', 'audit', 'admin']],
            'loan officer' => ['Loan Officer', ['meetings', 'files', 'mfi', 'outreach', 'savings', 'insurance', 'reports', 'credit', 'vicoba']],
            'cashier' => ['Cashier', ['meetings', 'files', 'mfi', 'savings', 'reports', 'accounting']],
            'accountant' => ['Accountant', ['meetings', 'files', 'mfi', 'outreach', 'savings', 'insurance', 'accounting', 'payroll', 'hr', 'compliance', 'reports', 'admin']],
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

    public function test_home_greets_by_name_and_lists_the_work_that_waits(): void
    {
        $institution = $this->createInstitution();
        $director = $this->createStaff($institution, 'Director');
        $director->update(['name' => 'Dr. Asha Juma']);
        $this->actingAs($director);

        $this->get(route('home'))->assertSee(', Asha</h1>', false)->assertSee('You are up to date');

        $this->createLoan($institution, ['status' => 'Pending']);

        $this->get(route('home'))->assertSeeInOrder(['Waiting for you', '1', 'Application', 'Waiting for a decision'])->assertDontSee('You are up to date');
    }

    public function test_work_that_waits_shows_where_only_the_sites_own_name_is_trusted(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Director'));
        $this->createLoan($institution, ['status' => 'Pending']);
        config(['app.url' => 'https://desk.example']);
        URL::forceRootUrl('https://desk.example');
        Request::setTrustedHosts(['^desk\.example$']);

        try {
            $this->get('https://desk.example/home')->assertOk()->assertSee('Waiting for a decision');
        } finally {
            Request::setTrustedHosts([]);
        }
    }

    public function test_home_of_the_platform_owner_is_the_console(): void
    {
        $this->actingAs($this->createStaff(null, 'Super'));

        $this->get(route('home'))->assertRedirect(route('saas.dashboard'));
        $this->get(route('saas.dashboard'))->assertOk()->assertSee(route('saas.institutions'))->assertDontSee('New borrower');
    }

    public function test_home_shows_every_app_at_once_as_an_icon_with_its_name(): void
    {
        $institution = $this->createInstitution();

        foreach (['Director' => true, 'Cashier' => false] as $role => $managesApps) {
            $page = $this->actingAs($this->createStaff($institution, $role))->get(route('home'))->assertOk();
            $this->assertSame(count($page->viewData('apps')), substr_count($page->getContent(), 'class="phone-app tint-'));
            // The store stands on the banner, before the apps.
            $managesApps ? $page->assertSeeInOrder(['phone-app is-store', 'App Store', 'Your apps'], false) : $page->assertDontSee('phone-app is-store', false);
        }
    }

    public function test_a_face_shows_the_first_letter_and_keeps_its_colour(): void
    {
        $face = fn (string $name): string => Blade::render('<x-avatar :name="$name" />', ['name' => $name]);

        $this->assertMatchesRegularExpression('/avatar-[0-7] .*>\s*A\s*<\/div>/s', $face('Aisha Juma'));
        $this->assertMatchesRegularExpression('/>\s*A\s*<\/div>/', $face('Dr. Asha Juma'));
        $this->assertStringContainsString('avatar-5', $face('Ab'));
        $this->assertSame($face('Aisha Juma'), $face('Aisha Juma'));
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
