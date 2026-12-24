<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class GenderEngagementTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function person(string $gender, array $attributes = []): Client
    {
        return tap($this->createClient($this->institution))->update(['gender' => $gender, ...$attributes]);
    }

    private function lend(Client $client, array $attributes = []): Loan
    {
        $product = LoanProduct::first() ?? $this->createLoanProduct($this->institution);

        return $this->createDisbursedLoan($this->institution, [
            'client_id' => $client->id, 'product_id' => $product->id, 'disbursement_date' => '2026-06-02', ...$attributes,
        ]);
    }

    private function figures(array $query = []): array
    {
        return $this->get(route('reports.gender', $query))->assertOk()->viewData('figures');
    }

    public function test_women_and_men_are_counted_apart(): void
    {
        $asha = $this->person('Female');
        $this->person('Female');
        $juma = $this->person('Male');
        app(RepaymentService::class)->record($this->lend($asha), 130000, '2026-06-10', 'Cash');
        $this->lend($juma, ['disbursed_amount' => 100000]);

        $figures = $this->figures();

        $this->assertSame([2.0, 1.0, 50.0], [$figures['Female']['registered'], $figures['Female']['engaged'], $figures['Female']['engagement_rate']]);
        $this->assertSame([300000.0, 130000.0, 200000.0], [$figures['Female']['disbursed'], $figures['Female']['collected'], $figures['Female']['portfolio']]);
        $this->assertSame([0.0, 100000.0], [$figures['Male']['engaged'], $figures['Male']['disbursed']]);
    }

    public function test_reversed_repayments_and_posted_interest_are_not_taking_part(): void
    {
        $client = $this->person('Female');
        app(RepaymentService::class)->record($this->lend($client), 130000, '2026-06-10', 'Cash');
        $this->assertSame(1.0, $this->figures()['Female']['engaged']);

        LoanRepayment::query()->update(['reversed_at' => now()]);
        $product = SavingsProduct::create(['name' => 'Akiba', 'code' => 'AKB', 'type' => 'savings', 'interest_rate' => 3, 'institution_id' => $this->institution->id, 'is_active' => true]);
        $account = SavingsAccount::create(['account_no' => 'SA-1', 'client_id' => $client->id, 'product_id' => $product->id, 'balance' => 500, 'status' => 'Active', 'institution_id' => $this->institution->id]);
        $transaction = $account->transactions()->create(['type' => 'Interest', 'amount' => 500, 'balance_before' => 0, 'balance_after' => 500]);
        $this->assertSame(0.0, $this->figures()['Female']['engaged']);

        $transaction->update(['type' => 'Deposit']);
        $this->assertSame([1.0, 500.0], [$this->figures()['Female']['engaged'], $this->figures()['Female']['savings']]);
    }

    public function test_group_loans_belong_to_neither_side(): void
    {
        $this->lend($this->person('Male'), ['client_type' => 'group']);

        $response = $this->get(route('reports.gender'))->assertOk()->assertSee('was lent to whole groups');

        $this->assertSame([0.0, 0.0], [$response->viewData('figures')['Male']['disbursed'], $response->viewData('figures')['Male']['borrowers']]);
    }

    public function test_ages_and_branches(): void
    {
        $branch = Branch::create(['name' => 'Mwanza', 'code' => 'MWZ', 'is_active' => true, 'institution_id' => $this->institution->id]);
        $this->person('Female', ['date_of_birth' => '2001-06-20', 'branch_id' => $branch->id]);
        $this->person('Male', ['date_of_birth' => '2001-06-21']);

        $response = $this->get(route('reports.gender'))->assertOk();
        $ages = $response->viewData('ages');

        // One turned 25 today, the other turns 25 tomorrow.
        $this->assertSame([1.0, 1.0], [$ages['25 to 35']['registered']['Female'], $ages['18 to 24']['registered']['Male']]);
        $this->assertSame(['Mwanza', 'No branch'], $response->viewData('byBranch')->keys()->all());
        $this->assertSame([1.0, 0.0], array_column(array_intersect_key($this->figures(['branch' => $branch->id]), ['Female' => 1, 'Male' => 1]), 'registered'));
    }

    public function test_other_institutions_are_left_out(): void
    {
        $other = $this->createInstitution('OTH');
        $this->createDisbursedLoan($other);
        $foreign = Branch::create(['name' => 'Far', 'code' => 'FAR', 'is_active' => true, 'institution_id' => $other->id]);

        $this->assertSame([0.0, 0.0], [$this->figures()['Male']['registered'], $this->figures()['Male']['portfolio']]);
        $this->get(route('reports.gender', ['branch' => $foreign->id]))->assertNotFound();
    }
}
