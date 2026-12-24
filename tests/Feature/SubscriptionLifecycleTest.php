<?php

namespace Tests\Feature;

use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Institution;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\SubscriptionService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SubscriptionLifecycleTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-10 09:00:00');
        $this->institution = $this->createInstitution();
    }

    private function plan(string $code, float $price, array $features = [], ?int $institutionId = null): Plan
    {
        return Plan::create([
            'code' => $code, 'name' => ucfirst(strtolower($code)), 'monthly_price' => $price, 'annual_discount_pct' => 20,
            'features' => $features + ['clients_limit' => 0, 'branches_limit' => 0, 'users_limit' => 0],
            'is_active' => true, 'institution_id' => $institutionId,
        ]);
    }

    private function subscriptions(): SubscriptionService
    {
        return app(SubscriptionService::class);
    }

    private function current(): ?Subscription
    {
        return $this->institution->currentSubscription()->first();
    }

    public function test_paid_plan_starts_only_when_its_invoice_is_paid(): void
    {
        $this->subscriptions()->startTrial($this->institution);
        $plan = $this->plan('GROWTH', 75000);

        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('billing.plan'), ['plan_id' => $plan->id, 'billing_months' => 1])->assertSessionHasNoErrors();

        $invoice = BillingInvoice::sole();
        $this->assertSame('Pending', $invoice->status);
        $this->assertEquals(75000, $invoice->amount);
        $this->assertSame('Trial', $this->current()->status);

        $this->post(route('billing.invoice.paid', $invoice))->assertForbidden();
        $this->subscriptions()->pay($invoice, 'Bank Transfer');

        $this->assertSame('Active', $this->current()->status);
        $this->assertSame($plan->id, $this->current()->plan_id);
        $this->assertSame('2026-04-10', $this->current()->end_date->toDateString());
        $this->assertSame(1, Subscription::where('status', 'Cancelled')->count());
    }

    public function test_an_invoice_cannot_be_paid_twice(): void
    {
        $invoice = $this->subscriptions()->choose($this->institution, $this->plan('GROWTH', 75000));
        $this->subscriptions()->pay($invoice, 'Cash');

        $this->assertThrows(fn () => $this->subscriptions()->pay($invoice, 'Cash'), ValidationException::class);
        $this->assertSame('2026-04-10', $this->current()->end_date->toDateString());
    }

    public function test_yearly_billing_applies_the_annual_discount(): void
    {
        $invoice = $this->subscriptions()->choose($this->institution, $this->plan('GROWTH', 100000), 12);
        $this->subscriptions()->pay($invoice, 'Cash');

        $this->assertEquals(960000, $invoice->amount);
        $this->assertSame('2027-03-10', $this->current()->end_date->toDateString());
    }

    public function test_unused_days_are_credited_when_the_plan_changes(): void
    {
        $this->subscriptions()->pay($this->subscriptions()->choose($this->institution, $this->plan('STARTER', 30000)), 'Cash');
        $this->travelTo('2026-03-26');

        $invoice = $this->subscriptions()->choose($this->institution, $this->plan('GROWTH', 75000));

        // 15 of the paid days remain: 30,000 x 15 / 30.
        $this->assertEquals(60000, $invoice->amount);
    }

    public function test_the_trial_cannot_be_started_again(): void
    {
        $trial = $this->subscriptions()->startTrial($this->institution)->plan;

        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('billing.plan'), ['plan_id' => $trial->id])->assertSessionHasErrors('plan_id');

        $this->assertSame(1, Subscription::count());
    }

    public function test_a_plan_too_small_for_current_records_is_refused(): void
    {
        $this->createClient($this->institution);
        $this->createClient($this->institution);

        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('billing.plan'), ['plan_id' => $this->plan('MINI', 1000, ['clients_limit' => 1])->id])
            ->assertSessionHasErrors('plan_id');

        $this->assertSame(0, BillingInvoice::count());
    }

    public function test_a_private_plan_is_hidden_from_other_institutions(): void
    {
        $private = $this->plan('CUSTOM', 5000, [], $this->createInstitution('OTH')->id);

        $this->actingAs($this->createStaff($this->institution, 'Director'));

        $this->get(route('billing.index'))->assertOk()->assertDontSee('Custom</', false);
        $this->post(route('billing.plan'), ['plan_id' => $private->id])->assertNotFound();
    }

    public function test_renewal_invoice_is_issued_once_and_continues_from_the_paid_date(): void
    {
        $this->subscriptions()->pay($this->subscriptions()->choose($this->institution, $this->plan('GROWTH', 75000)), 'Cash');

        $this->travelTo('2026-04-02');
        $this->artisan('saas:renew')->assertSuccessful();
        $this->assertSame(1, BillingInvoice::count());

        $this->travelTo('2026-04-03');
        $this->artisan('saas:renew')->assertSuccessful();
        $this->artisan('saas:renew')->assertSuccessful();
        $this->assertSame(2, BillingInvoice::count());

        $this->subscriptions()->pay(BillingInvoice::latest('id')->first(), 'Cash');
        $this->assertSame('2026-05-10', $this->current()->end_date->toDateString());
    }

    public function test_access_continues_through_the_grace_days_and_then_leaves_only_billing(): void
    {
        $this->subscriptions()->pay($this->subscriptions()->choose($this->institution, $this->plan('GROWTH', 75000)), 'Cash');
        $director = $this->createStaff($this->institution, 'Director');
        $cashier = $this->createStaff($this->institution, 'Cashier');

        $this->travelTo('2026-04-17');
        $this->actingAs($director)->get(route('dashboard'))->assertOk();

        $this->travelTo('2026-04-18');
        $this->actingAs($director->fresh())->get(route('dashboard'))->assertRedirect(route('billing.index'));
        $this->get(route('billing.index'))->assertOk();
        $this->actingAs($cashier)->get(route('dashboard'))->assertForbidden();
    }

    public function test_records_beyond_the_plan_limit_are_refused(): void
    {
        $this->subscriptions()->pay($this->subscriptions()->choose($this->institution, $this->plan('MINI', 1000, ['branches_limit' => 1])), 'Cash');
        $this->actingAs($this->createStaff($this->institution, 'Director'));

        $this->post(route('admin.branches.store'), ['name' => 'First', 'code' => 'B1'])->assertSessionHasNoErrors();
        $this->post(route('admin.branches.store'), ['name' => 'Second', 'code' => 'B2'])->assertSessionHasErrors('general');

        $this->assertSame(1, Branch::count());
    }

    public function test_csv_exports_need_a_plan_that_includes_them(): void
    {
        $this->subscriptions()->pay($this->subscriptions()->choose($this->institution, $this->plan('MINI', 1000, ['csv_export' => false])), 'Cash');
        $director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($director)->get(route('compliance.crb_export'))->assertForbidden();

        $this->subscriptions()->pay($this->subscriptions()->choose($this->institution, $this->plan('FULL', 2000, ['csv_export' => true])), 'Cash');
        Tenant::clear();
        $this->actingAs($director->fresh())->get(route('compliance.crb_export'))->assertOk();
    }

    public function test_staff_of_a_deactivated_institution_are_signed_out(): void
    {
        $director = $this->createStaff($this->institution, 'Director');
        $this->institution->update(['is_active' => false]);

        $this->actingAs($director)->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
