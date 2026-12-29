<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Services\Overviews;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class OverviewTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution('OVW');
    }

    public function test_every_app_starts_with_an_overview(): void
    {
        foreach (AppRegistry::all() as $key => $app) {
            $this->assertSame('Overview', $app['menu'][0]['label'], $key);
        }
    }

    public function test_the_overview_of_every_installed_app_opens(): void
    {
        $this->createDisbursedLoan($this->institution);
        $director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($director)->get(route('dashboard'))->assertOk();
        $apps = AppRegistry::visibleTo($director);
        $this->assertGreaterThan(8, count($apps));
        $page = $this->get(route('dashboard'));
        foreach ($apps as $app) {
            $page->assertSee('href="'.$app['url'].'"', false);
            $this->get($app['url'])->assertOk();
        }
    }

    public function test_the_figures_are_those_of_the_institution_only(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->createDisbursedLoan($this->createInstitution('OTH'));
        $director = $this->createStaff($this->institution, 'Director');
        $loan->schedules()->first()->update(['due_date' => today()->subDays(40)]);
        $this->actingAs($director)->get(route('dashboard'))->assertOk();

        $figures = fn (string $app) => collect(app(Overviews::class)->figures($app, $director))->pluck('value', 'label');
        $this->assertSame(['Portfolio' => 'TZS 300.0K', 'At risk' => '100%', 'PAR 30' => '100%'], $figures('reports')->only('Portfolio', 'At risk', 'PAR 30')->all());
        $this->assertSame('1', $figures('credit')['On the watchlist']);
        $this->assertSame('1', $figures('admin')['Users']);
    }

    public function test_staff_see_only_the_figures_whose_pages_they_may_open(): void
    {
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->get(route('dashboard'))->assertOk()->assertDontSee('Income and expenses')->assertDontSee(route('payroll.overview'))->assertDontSee('"'.route('accounting.overview').'"', false);
        $this->assertSame([], app(Overviews::class)->figures('accounting', $cashier));
        foreach (['accounting', 'payroll', 'compliance', 'credit', 'admin'] as $app) {
            $this->get(route($app.'.overview'))->assertForbidden();
        }
    }

    public function test_a_new_app_opens_on_its_overview(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->post(route('app.store.toggle', 'credit'), ['installed' => '0']);
        Tenant::clear();
        $this->post(route('app.store.toggle', 'credit'), ['installed' => '1'])->assertRedirect(route('credit.overview'));
    }
}
