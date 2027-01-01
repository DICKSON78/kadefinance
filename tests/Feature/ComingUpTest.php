<?php

namespace Tests\Feature;

use App\Models\BillingInvoice;
use App\Models\Coa;
use App\Models\Document;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\RepaymentSchedule;
use App\Models\SavingsProduct;
use App\Models\SupplierBill;
use App\Models\User;
use App\Services\ComingUp;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ComingUpTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-10 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    private function bill(Institution $institution, string $supplier, string $due): SupplierBill
    {
        return SupplierBill::create([
            'institution_id' => $institution->id, 'supplier' => $supplier, 'bill_no' => uniqid('B'), 'bill_date' => '2026-05-01', 'due_date' => $due, 'amount' => 50000, 'description' => 'Service',
            'coa_id' => Coa::withoutGlobalScopes()->where('institution_id', $institution->id)->where('type', 'Expense')->value('id'), 'created_by' => $this->director->id,
        ]);
    }

    /** @return array<string, array<string, mixed>> Title => row. */
    private function coming(?User $user = null): array
    {
        $this->actingAs($user ?? $this->director);

        return collect(app(ComingUp::class)->for(Auth::user()))->keyBy('title')->all();
    }

    public function test_a_bill_is_said_a_week_before_and_goes_when_it_is_paid(): void
    {
        $this->bill($this->institution, 'Far away', '2026-06-18');
        $near = $this->bill($this->institution, 'Umeme', '2026-06-17');
        $this->bill($this->createInstitution('OTH'), 'Not ours', '2026-06-11');

        $row = $this->coming()['1 bill to pay'];
        $this->assertSame('TZS 50,000. Umeme, 17 Jun 2026', $row['body']);
        $this->assertSame(route('accounting.bills.show', $near, false), $row['url']);
        $this->assertFalse($row['late']);

        $near->update(['paid' => 50000]);
        $this->assertArrayNotHasKey('1 bill to pay', $this->coming());
    }

    public function test_an_opened_bill_counts_again_when_it_is_late(): void
    {
        $bill = $this->bill($this->institution, 'Umeme', '2026-06-12');
        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 1);
        $this->getJson(route('alerts.feed', ['at' => route('accounting.bills.show', $bill, false)]))->assertJsonPath('badge', 0);

        // Another job is waiting, but the late bill stands above it.
        $this->createLoan($this->institution);
        $this->getJson(route('alerts.feed'))->assertJsonPath('waiting.0.title', '1 application')->assertJsonPath('waiting.1.title', '1 bill to pay');
        $this->postJson(route('alerts.read'))->assertOk();

        $this->travelTo('2026-06-13 09:00');
        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 1)->assertJsonPath('waiting.0.late', true)->assertJsonPath('waiting.0.body', 'TZS 50,000. Umeme, late since 12 Jun 2026');
    }

    public function test_bills_are_for_those_who_keep_the_books_and_an_auditor_is_not_asked_to_pay(): void
    {
        $this->bill($this->institution, 'Umeme', '2026-06-12');

        $this->assertArrayHasKey('1 bill to pay', $this->coming($this->createStaff($this->institution, 'Accountant')));
        foreach (['Cashier', 'Loan Officer', 'Auditor'] as $role) {
            $this->assertArrayNotHasKey('1 bill to pay', $this->coming($this->createStaff($this->institution, $role)), $role);
        }
    }

    public function test_the_morning_rings_once_on_the_days_that_matter_and_is_over_when_the_bill_is_paid(): void
    {
        $bill = $this->bill($this->institution, 'Umeme', '2026-06-12');
        $cashier = $this->createStaff($this->institution, 'Cashier');

        // Two days before is not a day that rings; the day before is.
        $this->artisan('alerts:morning')->assertSuccessful();
        $this->assertSame(0, $this->director->notifications()->count());
        $this->travelTo('2026-06-11 07:35');
        $this->artisan('alerts:morning')->assertSuccessful();
        $this->artisan('alerts:morning')->assertSuccessful();
        $this->assertSame(['1 bill to pay'], $this->director->notifications()->get()->pluck('data.title')->all());
        $this->assertSame(0, $cashier->notifications()->count());

        // The list and the ring speak of the same job, so the bell counts it once.
        $this->actingAs($this->director)->getJson(route('alerts.feed'))->assertJsonPath('badge', 1);
        $bill->update(['paid' => 50000]);
        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 0);
        $this->assertSame(0, $this->director->unreadNotifications()->count());
    }

    public function test_installments_come_to_the_officer_of_the_loan_and_the_link_shows_them(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $loan = $this->createLoan($this->institution, ['status' => 'Active', 'loan_officer_id' => $officer->id]);
        RepaymentSchedule::where('loan_id', $loan->id)->delete();
        foreach (['2026-06-12' => 1, '2026-07-12' => 2] as $due => $number) {
            RepaymentSchedule::create(['institution_id' => $this->institution->id, 'loan_id' => $loan->id, 'installment_no' => $number, 'due_date' => $due, 'principal' => 1000, 'interest' => 0, 'total' => 1000, 'balance' => 1000, 'status' => 'Pending']);
        }

        $this->assertStringStartsWith('TZS 1,000.', $this->coming($officer)['1 installment to collect']['body']);
        $this->assertArrayHasKey('1 installment to collect', $this->coming());
        $this->assertArrayNotHasKey('1 installment to collect', $this->coming($this->createStaff($this->institution, 'Loan Officer')));
        $this->actingAs($officer)->get(route('loans.active', ['due' => 3]))->assertOk()->assertSee($loan->loan_no);
        $this->travelTo('2026-06-20');
        $this->get(route('loans.active', ['due' => 3]))->assertOk()->assertDontSee($loan->loan_no);
    }

    public function test_only_a_deposit_that_somebody_must_pay_back_is_said(): void
    {
        $product = SavingsProduct::create(['institution_id' => $this->institution->id, 'name' => 'Fixed', 'code' => 'FX', 'interest_rate' => 8, 'is_active' => true]);
        $client = $this->createClient($this->institution);
        foreach (['FD-WAIT' => 'wait', 'FD-AGAIN' => 'renew'] as $number => $then) {
            FixedDeposit::create(['institution_id' => $this->institution->id, 'deposit_no' => $number, 'client_id' => $client->id, 'product_id' => $product->id, 'principal_amount' => 100000, 'interest_rate' => 8, 'tenor_days' => 90, 'start_date' => '2026-03-15', 'maturity_date' => '2026-06-13', 'expected_interest' => 2000, 'maturity_amount' => 102000, 'status' => 'Active', 'at_maturity' => $then, 'created_by' => $this->director->id]);
        }

        $this->assertStringStartsWith('TZS 102,000.', $this->coming()['1 fixed deposit to pay back']['body']);
        $this->get(route('savings.fixed_deposits', ['ending' => 1]))->assertOk()->assertSee('FD-WAIT')->assertDontSee('FD-AGAIN');
    }

    public function test_a_paper_that_expires_is_said_until_a_newer_one_comes(): void
    {
        $client = $this->createClient($this->institution);
        $paper = fn (string $expires) => $client->documents()->create(['institution_id' => $this->institution->id, 'type' => 'Business licence', 'name' => 'a.pdf', 'path' => uniqid().'.pdf', 'size' => 1, 'expires_on' => $expires, 'verdict' => Document::ACCEPTED]);
        $paper('2026-06-25');
        $this->assertSame(route('clients.show', $client, false), $this->coming()['1 paper that expires']['url']);

        $paper('2027-06-25');
        $this->assertArrayNotHasKey('1 paper that expires', $this->coming());
    }

    public function test_an_unpaid_plan_is_said_to_the_director_and_to_the_owner_of_the_platform(): void
    {
        BillingInvoice::create(['institution_id' => $this->institution->id, 'invoice_no' => 'FD-9', 'billing_period' => '2026-06', 'amount' => 50000, 'status' => 'Pending', 'issued_at' => '2026-06-05', 'due_date' => '2026-06-12']);
        $owner = $this->createStaff(null, 'Super');

        $this->assertArrayHasKey('1 plan invoice to pay', $this->coming());
        $this->assertArrayNotHasKey('1 plan invoice to pay', $this->coming($this->createStaff($this->institution, 'Cashier')));
        Tenant::clear();
        $this->assertStringContainsString($this->institution->name, $this->coming($owner)['1 plan invoice not paid yet']['body']);
    }
}
