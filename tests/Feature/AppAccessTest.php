<?php

namespace Tests\Feature;

use App\Models\AppRule;
use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Support\AppAccess;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AppAccessTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    /** @var array<string, User> */
    private array $staff = [];

    /** @var array<string, Role> */
    private array $roles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        foreach (['director' => 'Director', 'cashier' => 'Cashier', 'officer' => 'Loan Officer', 'auditor' => 'Auditor'] as $key => $name) {
            $this->roles[$key] = Role::firstOrCreate(['code' => str($name)->snake()->toString()], ['name' => $name, 'is_system' => true, 'is_active' => true]);
            $this->staff[$key] = $this->createStaff($this->institution, $name);
            $this->staff[$key]->roles()->attach($this->roles[$key]);
        }
    }

    private function as(string $who): static
    {
        Tenant::clear();
        app(AppAccess::class)->forget();

        return $this->actingAs($this->staff[$who]->fresh());
    }

    private function role(string $role, string $app, bool $sees): void
    {
        $this->as('director')->post(route('users.access.save'), ['apps' => [$app], 'roles' => [$this->roles[$role]->id], 'sees' => $sees ? [$this->roles[$role]->id => [$app => 1]] : []])->assertSessionHasNoErrors();
    }

    private function person(string $who, string $app, string $choice): void
    {
        $this->as('director')->put(route('users.access.person.save', $this->staff[$who]), ['choice' => [$app => $choice]])->assertSessionHasNoErrors();
    }

    /** @return list<string> */
    private function apps(string $who): array
    {
        $this->as($who);

        return array_keys(AppRegistry::visibleTo($this->staff[$who]->fresh()));
    }

    public function test_an_app_closed_to_a_role_loses_its_icon_and_its_pages(): void
    {
        $this->as('cashier')->get(route('savings.index'))->assertOk();
        $this->assertContains('savings', $this->apps('cashier'));

        $this->role('cashier', 'savings', false);

        $this->assertNotContains('savings', $this->apps('cashier'));
        $this->as('cashier')->get(route('savings.index'))->assertForbidden()->assertSee('not among the apps you were given');
        $this->as('officer')->get(route('savings.index'))->assertOk();
        $this->assertTrue(AuditLog::where('summary', 'like', '%Savings%')->exists());
    }

    public function test_an_app_given_to_a_role_opens_and_the_usual_choice_leaves_no_rule(): void
    {
        $this->as('officer')->get(route('accounting.money'))->assertForbidden();
        $this->role('officer', 'accounting', true);
        $this->as('officer')->get(route('accounting.money'))->assertOk();

        $this->role('officer', 'accounting', false);
        $this->assertSame(0, AppRule::withoutGlobalScopes()->count());
        $this->as('officer')->get(route('accounting.money'))->assertForbidden();
    }

    public function test_the_choice_for_a_person_goes_before_that_of_the_role(): void
    {
        $this->role('cashier', 'savings', false);
        $this->person('cashier', 'savings', 'yes');
        $this->as('cashier')->get(route('savings.index'))->assertOk();

        $this->person('cashier', 'savings', 'role');
        $this->as('cashier')->get(route('savings.index'))->assertForbidden();
    }

    public function test_who_installs_apps_is_chosen(): void
    {
        $this->as('officer')->post(route('app.store.toggle', 'outreach'), ['installed' => '0'])->assertForbidden();
        $this->person('officer', AppAccess::STORE, 'yes');
        $this->as('officer')->get(route('app.store.index'))->assertOk();
        $this->post(route('app.store.toggle', 'outreach'), ['installed' => '0'])->assertRedirect();
        $this->assertFalse($this->institution->fresh()->appInstalled('outreach'));
        // It gives the App Store and nothing else of the director.
        $this->get(route('users.access'))->assertForbidden();

        $this->person('officer', AppAccess::STORE, 'no');
        $this->as('officer')->get(route('app.store.index'))->assertForbidden();
    }

    public function test_directors_auditors_and_oneself_are_never_narrowed(): void
    {
        $this->as('director');
        foreach (['director', 'auditor'] as $who) {
            $this->post(route('users.access.save'), ['apps' => ['savings'], 'roles' => [$this->roles[$who]->id]]);
            $this->put(route('users.access.person.save', $this->staff[$who]), ['choice' => ['savings' => 'no']]);
        }

        $this->assertSame(0, AppRule::withoutGlobalScopes()->count());
        $this->assertContains('savings', $this->apps('auditor'));
    }

    public function test_only_who_manages_users_chooses_and_only_inside_the_institution(): void
    {
        $this->as('officer')->get(route('users.access'))->assertForbidden();
        $this->post(route('users.access.save'), ['apps' => ['savings'], 'roles' => []])->assertForbidden();

        $stranger = $this->createStaff($this->createInstitution('OTH'), 'Cashier');
        $this->as('director')->get(route('users.access.person', $stranger))->assertNotFound();
        $this->put(route('users.access.person.save', $stranger), ['choice' => ['savings' => 'no']])->assertNotFound();
    }

    public function test_every_tab_opens(): void
    {
        $this->as('director');
        foreach (['roles', 'people', 'install'] as $show) {
            $this->get(route('users.access', ['show' => $show]))->assertOk();
        }
        $this->get(route('users.access.person', $this->staff['cashier']))->assertOk()->assertSee('As the role: yes');
        $this->get(route('users.access.person', $this->staff['auditor']))->assertOk()->assertSee('Nothing to choose here');
    }
}
