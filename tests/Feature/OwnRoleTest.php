<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Support\Abilities;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class OwnRoleTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    /** @param  list<string>  $abilities */
    private function role(array $abilities, string $name = 'Branch manager'): Role
    {
        $this->post(route('users.roles.store'), ['name' => $name, 'abilities' => $abilities])->assertSessionHasNoErrors();

        return Role::where('name', $name)->sole();
    }

    private function staffWith(Role $role): User
    {
        $email = uniqid().'@test.example';
        $this->post(route('users.store'), ['name' => 'Staff', 'email' => $email, 'password' => 'Ndizi-Mbivu-7', 'password_confirmation' => 'Ndizi-Mbivu-7', 'role_id' => $role->id])->assertSessionHasNoErrors();

        return User::where('email', $email)->sole();
    }

    public function test_staff_with_an_own_role_may_do_exactly_what_it_says(): void
    {
        $user = $this->staffWith($this->role(['clients.manage', 'savings.view']));
        $loan = $this->createLoan($this->institution);

        $this->assertEqualsCanonicalizing(['clients.manage', 'savings.view'], Abilities::of($user));
        $this->actingAs($user)->get(route('clients.create'))->assertOk();
        $this->post(route('loans.approve', $loan))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_a_role_named_like_the_owner_gives_nothing_more(): void
    {
        $user = $this->staffWith($this->role(['savings.view'], 'Super'));

        $this->assertFalse($user->isSuperAdmin());
        $this->assertSame(['savings.view'], Abilities::of($user));
    }

    public function test_somebody_who_manages_users_cannot_give_or_take_more_than_they_have(): void
    {
        $clerk = $this->staffWith($this->role(['users.manage', 'savings.view'], 'Office clerk'));
        $directorRole = Role::firstOrCreate(['code' => 'director'], ['name' => 'Director', 'is_system' => true, 'is_active' => true]);
        $this->actingAs($clerk);

        $this->post(route('users.roles.store'), ['name' => 'Mine', 'abilities' => ['savings.view', 'loans.writeoff']])->assertSessionHasErrors('abilities.1');
        $this->post(route('users.store'), ['name' => 'X', 'email' => 'x@test.example', 'password' => 'Ndizi-Mbivu-7', 'password_confirmation' => 'Ndizi-Mbivu-7', 'role_id' => $directorRole->id])->assertSessionHasErrors('role_id');
        $this->put(route('users.update', $this->director), ['name' => 'D', 'email' => $this->director->email, 'password' => 'Ndizi-Mbivu-8', 'password_confirmation' => 'Ndizi-Mbivu-8', 'role_id' => $directorRole->id])->assertForbidden();
        $this->put(route('users.update', $clerk), ['name' => 'C', 'email' => $clerk->email, 'role_id' => $directorRole->id])->assertSessionHasErrors('role_id');
        $this->assertNotContains('loans.writeoff', Abilities::of($clerk->fresh()));
    }

    public function test_the_platform_is_never_part_of_a_role(): void
    {
        $this->post(route('users.roles.store'), ['name' => 'Boss', 'abilities' => ['platform.manage']])->assertSessionHasErrors('abilities.0');
        $role = $this->role(['savings.view']);
        $role->permissions()->create(['module' => 'platform', 'permission' => 'platform.manage']);

        $this->assertSame(['savings.view'], Abilities::ofRole($role->fresh()));
    }

    public function test_a_role_can_be_copied_changed_switched_off_and_removed_when_unused(): void
    {
        $cashier = Role::firstOrCreate(['code' => 'cashier'], ['name' => 'Cashier', 'is_system' => true, 'is_active' => true]);
        $this->get(route('users.roles.create', ['from' => $cashier->id]))->assertOk()->assertViewHas('chosen', fn (array $chosen) => in_array('savings.transact', $chosen, true));
        $role = $this->role(['savings.view', 'savings.transact']);
        $user = $this->staffWith($role);
        $this->get(route('users.roles'))->assertOk()->assertSee('Branch manager');

        $this->put(route('users.roles.update', $role), ['name' => 'Branch manager', 'abilities' => ['savings.view'], 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['savings.view'], Abilities::of($user->fresh()));
        $this->put(route('users.roles.update', $role), ['name' => 'Branch manager', 'abilities' => ['savings.view']]);
        $this->assertSame([], Abilities::of($user->fresh()));

        $this->delete(route('users.roles.destroy', $role))->assertSessionHasErrors('general');
        $user->roles()->detach();
        $this->delete(route('users.roles.destroy', $role))->assertSessionHasNoErrors();
        $this->assertModelMissing($role);
    }

    public function test_roles_stay_within_their_institution(): void
    {
        $role = $this->role(['savings.view']);

        Tenant::clear();
        $other = $this->createInstitution('OTH');
        $stranger = $this->createStaff($other, 'Director');
        $this->actingAs($stranger)->get(route('users.roles.edit', $role))->assertNotFound();
        $this->get(route('users.create'))->assertOk()->assertDontSee('Branch manager');
        $this->post(route('users.store'), ['name' => 'X', 'email' => 'x@test.example', 'password' => 'Ndizi-Mbivu-7', 'password_confirmation' => 'Ndizi-Mbivu-7', 'role_id' => $role->id])->assertSessionHasErrors('role_id');
        $worker = $this->createStaff($other, 'Nobody');
        $worker->roles()->attach($role);
        $this->assertSame([], Abilities::of($worker->fresh()));
    }

    public function test_every_ability_has_a_name_or_belongs_to_the_platform(): void
    {
        $named = array_diff(array_merge(...array_values(array_map(array_keys(...), config('ability_names')))), ['for']);
        $all = array_diff(array_keys(config('permissions')), ['platform.manage']);
        sort($named);
        sort($all);

        $this->assertSame($all, $named);
    }
}
