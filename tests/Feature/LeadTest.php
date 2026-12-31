<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Lead;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Originator;
use App\Models\User;
use App\Services\Alerts;
use App\Services\LendingLimits;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private LoanProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->product = $this->createLoanProduct($this->institution, ['min_duration' => 1, 'max_duration' => 12]);
        $this->actingAs($this->director);
    }

    private function agent(float $commission = 2): Originator
    {
        $this->post(route('loans.originators.store'), ['name' => 'Juma Agent', 'kind' => 'Agent', 'commission_pct' => $commission])->assertSessionHasNoErrors();

        return Originator::sole();
    }

    private function brought(Originator $agent): Loan
    {
        $loan = $this->createLoan($this->institution, ['product_id' => $this->product->id, 'originator_id' => $agent->id, 'status' => 'Approved']);
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), ...$this->toBank()])->assertSessionHasNoErrors();

        return $loan->fresh();
    }

    public function test_a_lead_becomes_a_client_and_then_an_application(): void
    {
        $agent = $this->agent();
        $this->post(route('leads.store'), ['first_name' => 'Asha', 'last_name' => 'Musa', 'phone' => '0713000111', 'source' => 'Agent', 'originator_id' => $agent->id, 'product_id' => $this->product->id, 'amount' => 400000, 'tenor' => 4])->assertSessionHasNoErrors();
        $lead = Lead::sole();
        $this->post(route('leads.note', $lead), ['note' => 'Wants stock', 'follow_up_on' => '2027-03-03'])->assertSessionHasNoErrors();
        $this->assertSame('Talking', $lead->fresh()->status);
        $this->get(route('leads.show', $lead))->assertOk()->assertSee('Wants stock');
        $this->get(route('leads.index'))->assertOk()->assertSee('Asha Musa');

        $this->get(route('clients.create', ['lead' => $lead->id]))->assertOk()->assertSee('value="0713000111"', false);
        $this->post(route('clients.store'), ['lead_id' => $lead->id, 'first_name' => 'Asha', 'last_name' => 'Musa', 'gender' => 'Female', 'phone' => '0713000111', 'dependents' => '', 'monthly_income' => '', 'monthly_expenses' => '', 'estimated_assets' => ''])->assertRedirect(route('leads.show', $lead));
        $client = Client::sole();
        $this->assertSame($client->id, $lead->fresh()->client_id);

        $this->get(route('loans.create', ['lead' => $lead->id]))->assertOk()->assertSee('Juma Agent');
        $this->post(route('loans.store'), ['payout_method' => 'Cash', 'lead_id' => $lead->id, 'client_id' => $client->id, 'product_id' => $this->product->id, 'applied_amount' => 400000, 'tenor' => 4, 'originator_id' => $agent->id])->assertSessionHasNoErrors();
        $this->assertSame(['Applied', Loan::sole()->id], [$lead->fresh()->status, $lead->fresh()->loan_id]);
        $this->assertSame($agent->id, Loan::sole()->originator_id);
    }

    public function test_somebody_already_on_file_is_pointed_out(): void
    {
        $client = $this->createClient($this->institution);
        $this->post(route('leads.store'), ['first_name' => 'Bob', 'last_name' => 'C', 'phone' => '+255712345678', 'source' => 'Call']);
        $lead = Lead::sole();

        $this->get(route('leads.show', $lead))->assertSee($client->client_no);
        $this->post(route('leads.link', $lead), ['client_id' => $client->id])->assertSessionHasNoErrors();
        $this->assertSame($client->id, $lead->fresh()->client_id);
    }

    public function test_a_new_lead_waits_in_front_of_its_officer_only(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->post(route('leads.store'), ['first_name' => 'A', 'last_name' => 'B', 'phone' => '0713', 'source' => 'Call', 'assigned_to' => $officer->id]);
        $has = fn (User $user): bool => collect(app(Alerts::class)->waitingFor($user))->contains('url', route('leads.index', absolute: false));

        $this->assertSame([true, false], [$has($officer), $has($this->director)]);
    }

    public function test_commission_is_owed_at_the_payout_paid_and_reversed(): void
    {
        $agent = $this->agent();
        $loan = $this->brought($agent);
        $this->assertJournal(['5750' => 6000, '2670' => -6000], 'originator_commission', $loan->id);
        $pay = fn (float $amount) => $this->post(route('loans.originators.pay', $agent), ['amount' => $amount, 'paid_on' => today()->toDateString(), 'payment_method' => 'Bank']);

        $pay(6001)->assertSessionHasErrors('general');
        $pay(4000)->assertSessionHasNoErrors();
        $this->assertJournal(['2670' => 4000, '1100' => -4000], 'originator_payment');
        $this->assertSame(2000.0, $agent->owed());
        $this->get(route('loans.originators'))->assertOk()->assertSee('2,000');
        $this->get(route('loans.originators.show', $agent))->assertOk()->assertSee($loan->loan_no);

        $this->post(route('loans.originators.reverse', $agent->payments()->sole()), ['reason' => 'Wrong person'])->assertSessionHasNoErrors();
        $this->assertSame(6000.0, $agent->owed());
        $this->assertJournal(['2670' => -4000, '1100' => 4000], 'originator_payment_reversal');
    }

    public function test_a_payout_taken_back_takes_the_commission_with_it(): void
    {
        $agent = $this->agent();
        $loan = $this->brought($agent);

        $this->post(route('loans.undo_payout', $loan), ['reason' => 'Not collected'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $agent->owed());
        $this->assertJournal(['5750' => -6000, '2670' => 6000], 'originator_commission_reversal');

        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame(6000.0, $agent->owed());
    }

    public function test_those_who_borrow_together_share_income_and_debt(): void
    {
        $wife = $this->createClient($this->institution);
        $wife->update(['monthly_income' => 500000, 'monthly_expenses' => 200000, 'loan_limit' => 500000]);
        $loan = $this->createLoan($this->institution, ['product_id' => $this->product->id, 'monthly_income' => 400000, 'monthly_expenses' => 300000]);

        $this->post(route('loans.co_borrowers.store', $loan), ['client_id' => $wife->id, 'relationship' => 'Wife'])->assertSessionHasNoErrors();
        $this->post(route('loans.co_borrowers.store', $loan), ['client_id' => $wife->id])->assertSessionHasErrors('general');
        $loan = $loan->fresh();
        $this->assertSame(400000.0, $loan->monthlyCapacity());
        $limits = app(LendingLimits::class);
        $this->assertSame([], $limits->problems($loan, 300000));
        $this->assertStringContainsString('borrows together', implode(' ', $limits->problems($loan, 600000)));

        $loan->update(['status' => 'Approved']);
        $this->assertSame(300000.0, $limits->owedBy($wife));
        $this->get(route('clients.show', $wife))->assertOk()->assertSee($loan->loan_no);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Borrowing together');
    }

    public function test_a_guarantor_cannot_borrow_together_and_nobody_joins_a_paid_out_loan(): void
    {
        $person = $this->createClient($this->institution);
        $person->update(['phone' => '0755111222']);
        $guarantor = Guarantor::create(['first_name' => 'G', 'last_name' => 'T', 'phone' => '+255755111222', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $loan = $this->createLoan($this->institution, ['product_id' => $this->product->id, 'guarantor1_id' => $guarantor->id]);

        $this->post(route('loans.co_borrowers.store', $loan), ['client_id' => $person->id])->assertSessionHasErrors('general');
        $loan->update(['status' => 'Disbursed', 'guarantor1_id' => null]);
        $this->post(route('loans.co_borrowers.store', $loan), ['client_id' => $person->id])->assertForbidden();
    }

    public function test_the_agreement_opens_for_a_loan_with_a_guarantor(): void
    {
        $guarantor = Guarantor::create(['first_name' => 'Grace', 'last_name' => 'T', 'phone' => '0755111222', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $loan = $this->createDisbursedLoan($this->institution, ['product_id' => $this->product->id, 'guarantor1_id' => $guarantor->id]);

        ob_start();
        $answer = $this->get(route('loans.agreement', $loan));
        $pdf = ob_get_clean();
        $answer->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf.$answer->getContent());
    }

    public function test_roles_and_other_institutions_are_kept_out(): void
    {
        $agent = $this->agent();
        $this->post(route('leads.store'), ['first_name' => 'A', 'last_name' => 'B', 'phone' => '0713', 'source' => 'Call']);
        $lead = Lead::sole();

        $this->actingAs($this->createStaff($this->institution, 'Cashier'));
        $this->get(route('leads.index'))->assertForbidden();
        $this->post(route('loans.originators.pay', $agent))->assertForbidden();
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->put(route('loans.originators.update', $agent))->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('leads.show', $lead))->assertNotFound();
        $this->get(route('loans.originators.show', $agent))->assertNotFound();
    }
}
