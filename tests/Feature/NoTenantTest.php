<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\District;
use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Region;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** The platform owner looks after the platform, and never opens what an institution keeps. */
class NoTenantTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private function owner(): User
    {
        return User::create(['name' => 'Owner', 'username' => 'owner', 'email' => 'owner@test.example', 'password' => bcrypt('password'), 'account_type' => 'Super', 'is_active' => true]);
    }

    public function test_the_platform_owner_opens_no_page_of_an_institution(): void
    {
        $institution = $this->createInstitution();
        $client = $this->createClient($institution);
        $this->actingAs($this->owner());

        // An old way in: a session that had chosen an institution.
        $this->withSession(['hq_tenant_id' => $institution->id])->get(route('clients.show', $client))->assertForbidden()->assertSee('belongs to an institution');
        $this->getJson(route('crm.index'))->assertForbidden();
        $this->post(route('clients.store'), ['first_name' => 'Asha'])->assertForbidden();
        $this->delete(route('records.destroy', ['client', $client->id]))->assertForbidden();
        $this->assertFalse(Route::has('saas.context.set'));
    }

    public function test_only_pages_of_the_platform_and_of_ones_own_account_open(): void
    {
        $this->createInstitution();
        $this->actingAs($this->owner());
        $open = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteItem $route) => in_array('GET', $route->methods(), true) && $route->getName() && ! str_contains($route->uri(), '{') && in_array('auth', $route->gatherMiddleware(), true))
            ->mapWithKeys(fn (RouteItem $route) => [$route->getName() => $this->get('/'.$route->uri())->getStatusCode()]);

        $this->assertSame([], $open->filter(fn (int $status) => $status === 404 || $status >= 500)->all());
        $this->assertEqualsCanonicalizing([
            'find', 'home', 'dashboard', 'alerts.index', 'alerts.feed', 'settings.index', 'users.index', 'users.create', 'users.profile',
            'saas.dashboard', 'saas.institutions', 'saas.support', 'saas.payments', 'saas.plans', 'saas.apps', 'saas.lists',
        ], $open->reject(403)->keys()->all());
    }

    public function test_the_platform_has_no_ability_inside_an_institution(): void
    {
        $gate = Gate::forUser($this->owner());

        $this->assertTrue($gate->allows('platform.manage'));
        foreach (array_diff(array_keys(config('permissions')), ['platform.manage', 'settings.manage', 'users.manage']) as $ability) {
            $this->assertFalse($gate->allows($ability), $ability);
        }
    }

    public function test_the_team_page_shows_only_people_of_the_platform(): void
    {
        $director = $this->createStaff($this->createInstitution(), 'Director');
        $owner = $this->owner();

        $this->actingAs($owner)->get(route('users.index'))->assertOk()->assertSee('owner@test.example')->assertDontSee($director->email);
        $this->get(route('users.edit', $director))->assertNotFound();
        $this->delete(route('users.destroy', $director))->assertNotFound();
        $this->delete(route('users.two_factor.reset', $director))->assertNotFound();
        $this->get(route('users.edit', $owner))->assertOk();
    }

    public function test_the_page_of_an_institution_counts_its_use_and_shows_none_of_its_data(): void
    {
        $institution = $this->createInstitution();
        $director = $this->createStaff($institution, 'Director');
        $cashier = $this->createStaff($institution, 'Cashier');
        $loan = $this->createLoan($institution);
        $client = $loan->client;

        $page = $this->actingAs($this->owner())->get(route('saas.institutions.show', $institution))->assertOk();
        $page->assertSee($director->email)->assertDontSee($cashier->email)->assertDontSee($loan->loan_no)->assertDontSee($client->phone);
        $this->assertSame(1, $page->viewData('usage')['clients_limit'][0]);
        $this->assertSame(2, $page->viewData('usage')['users_limit'][0]);
    }

    public function test_the_platform_opens_an_institution_with_its_director_and_can_stop_it(): void
    {
        InstitutionType::firstOrCreate(['name' => 'Tier 3'], ['code' => 'T3', 'is_active' => true, 'sort_order' => 1]);
        $data = ['institution_name' => 'Umoja Saccos', 'institution_type' => 'Tier 3', 'name' => 'Asha Juma', 'email' => 'asha@umoja.test', 'password' => 'Karibu-Umoja-27', 'password_confirmation' => 'Karibu-Umoja-27',
            'region_id' => ($region = Region::firstOrCreate(['name' => 'Mbeya']))->id, 'district_id' => District::firstOrCreate(['name' => 'Rungwe', 'region_id' => $region->id])->id,
            'tin_no' => '123-456-789', 'branch_name' => 'Tukuyu', 'apps' => ['', 'savings']];
        $this->actingAs($this->owner());

        // The same steps as on the page where people register themselves.
        $this->get(route('saas.institutions'))->assertOk()->assertSeeInOrder(['Registration', 'Main office', 'Apps', 'Director', 'tin_no', 'branch_name', 'password_confirmation'])->assertDontSee('id="terms"', false);
        $this->post(route('saas.institutions.store'), ['email' => 'bad', 'district_id' => null] + $data)->assertSessionHasErrors(['email', 'district_id']);
        $this->post(route('saas.institutions.store'), $data)->assertSessionHasNoErrors();
        $institution = Institution::where('name', 'Umoja Saccos')->sole();
        $director = User::where('email', 'asha@umoja.test')->sole();
        $this->assertSame([$institution->id, 'Trial', true], [$director->institution_id, $institution->currentSubscription->status, $director->can('loans.approve')]);

        $this->assertSame(['123-456-789', 'Tukuyu', true, false], [$institution->tin_no, $director->branch->name, $institution->appInstalled('savings'), $institution->appInstalled('vicoba')]);

        $this->post(route('saas.institutions.store'), ['id' => $institution->id, 'name' => 'Umoja', 'code' => $institution->code])->assertSessionHasNoErrors();
        $this->post(route('saas.institutions.toggle', $institution))->assertSessionHasNoErrors();
        $this->assertSame(['Umoja', false], [$institution->fresh()->name, $institution->fresh()->is_active]);
        // The institution can read what the platform did to it.
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('institution_id', $institution->id)->where('summary', 'like', '%switched off%')->exists());
        $this->actingAs($director)->get(route('home'))->assertRedirect(route('login'));
    }

    public function test_money_that_came_is_written_on_the_invoice(): void
    {
        $invoice = BillingInvoice::create(['institution_id' => $this->createInstitution()->id, 'invoice_no' => 'FD-9', 'billing_period' => '2027-01', 'amount' => 50000, 'status' => 'Pending', 'issued_at' => today()->subMonth(), 'due_date' => today()->subDay()]);
        $this->actingAs($this->owner());

        $this->get(route('saas.payments', ['show' => 'waiting']))->assertOk()->assertSee('FD-9')->assertSee('Late');
        $this->get(route('saas.payments', ['show' => 'paid']))->assertOk()->assertDontSee('FD-9');
    }
}
