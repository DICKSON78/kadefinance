<?php

namespace Tests\Feature;

use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class TenantUserIsolationTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private function payload(string $roleCode, array $overrides = []): array
    {
        return [
            'name' => 'New Person',
            'username' => 'newperson',
            'email' => 'new@test.example',
            'password' => 'Ndizi-Mbivu-7',
            'password_confirmation' => 'Ndizi-Mbivu-7',
            'role_id' => Role::where('code', $roleCode)->sole()->id,
            'is_active' => 1,
            ...$overrides,
        ];
    }

    public function test_director_creates_staff_in_their_own_institution(): void
    {
        $institution = $this->createInstitution();

        $this->actingAs($this->createStaff($institution, 'Director'))
            ->post(route('users.store'), $this->payload('cashier'))
            ->assertSessionHasNoErrors()->assertRedirect(route('users.index'));

        $user = User::where('username', 'newperson')->sole();
        $this->assertSame($institution->id, $user->institution_id);
        $this->assertTrue($user->can('loans.disburse'));
        $this->assertFalse($user->can('users.manage'));
    }

    public function test_changing_a_role_replaces_the_old_permissions(): void
    {
        $institution = $this->createInstitution();
        $cashier = $this->createStaff($institution, 'Cashier');

        $this->actingAs($this->createStaff($institution, 'Director'))
            ->put(route('users.update', $cashier), $this->payload('accountant', ['password' => '', 'password_confirmation' => '']))
            ->assertSessionHasNoErrors();

        $cashier = User::find($cashier->id);
        $this->assertTrue($cashier->can('accounting.manage'));
        $this->assertFalse($cashier->can('loans.disburse'));
    }

    public function test_user_form_does_not_offer_the_platform_owner_role_to_a_director(): void
    {
        $role = Role::where('code', 'super_admin')->sole();

        $this->actingAs($this->createStaff($this->createInstitution(), 'Director'))
            ->get(route('users.create'))->assertOk()
            ->assertViewHas('roles', fn ($roles) => $roles->isNotEmpty() && ! $roles->contains($role));
    }

    public function test_director_cannot_grant_the_platform_owner_role(): void
    {
        $director = $this->createStaff($this->createInstitution(), 'Director');

        $this->actingAs($director)->post(route('users.store'), $this->payload('super_admin'))->assertSessionHasErrors('role_id');
        $this->actingAs($director)->put(route('users.update', $director), $this->payload('super_admin'))->assertSessionHasErrors('role_id');

        $this->assertDatabaseMissing('users', ['username' => 'newperson']);
        $this->assertFalse(User::find($director->id)->isSuperAdmin());
    }

    public function test_users_of_another_institution_are_not_found(): void
    {
        $director = $this->createStaff($this->createInstitution('AAA'), 'Director');
        $foreign = $this->createStaff($this->createInstitution('BBB'), 'Cashier');

        $this->actingAs($director);
        $this->get(route('users.edit', $foreign))->assertNotFound();
        $this->put(route('users.update', $foreign), $this->payload('director'))->assertNotFound();
        $this->delete(route('users.destroy', $foreign))->assertNotFound();

        $this->assertSame('Cashier', $foreign->fresh()->account_type);
    }

    public function test_branch_of_another_institution_is_rejected(): void
    {
        $director = $this->createStaff($this->createInstitution('AAA'), 'Director');
        $branch = Branch::create(['name' => 'Foreign', 'code' => 'FB', 'institution_id' => $this->createInstitution('BBB')->id, 'is_active' => true]);

        $this->actingAs($director)
            ->post(route('users.store'), $this->payload('cashier', ['branch_id' => $branch->id]))
            ->assertSessionHasErrors('branch_id');
    }

    public function test_loan_of_another_institution_is_not_found(): void
    {
        $director = $this->createStaff($this->createInstitution('AAA'), 'Director');
        $loan = $this->createLoan($this->createInstitution('BBB'));

        $this->actingAs($director)->post(route('loans.approve', $loan))->assertNotFound();

        $this->assertSame('Pending', $loan->newQueryWithoutScopes()->find($loan->id)->status);
    }

    public function test_only_the_platform_owner_marks_an_invoice_paid(): void
    {
        $institution = $this->createInstitution();
        $plan = Plan::create(['name' => 'Basic', 'code' => 'BASIC-T', 'monthly_price' => 50000, 'features' => [], 'is_active' => true]);
        $subscription = Subscription::create(['institution_id' => $institution->id, 'plan_id' => $plan->id, 'status' => 'Active', 'start_date' => today(), 'price_per_month' => 50000]);
        $invoice = BillingInvoice::create([
            'invoice_no' => 'INV-1', 'billing_period' => '2026-12', 'institution_id' => $institution->id, 'subscription_id' => $subscription->id,
            'amount' => 50000, 'status' => 'Pending', 'issued_at' => today(), 'due_date' => today(),
        ]);

        $this->actingAs($this->createStaff($institution, 'Director'))->post(route('billing.invoice.paid', $invoice))->assertForbidden();
        $this->assertSame('Pending', $invoice->fresh()->status);

        $this->actingAs($this->createStaff(null, 'Super'))->post(route('billing.invoice.paid', $invoice))->assertRedirect();
        $this->assertSame('Paid', $invoice->fresh()->status);
    }
}
