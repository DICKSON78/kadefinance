<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Services\RepaymentService;
use App\Services\SavingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SavingsRulesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private SavingsProduct $product;

    private Loan $loan;

    private SavingsAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-01');
        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution);
        $this->product = SavingsProduct::create(['name' => 'Ordinary', 'code' => 'ORD', 'type' => 'savings', 'interest_rate' => 10, 'days_in_year' => '365', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->account = SavingsAccount::create(['account_no' => 'ACC-1', 'client_id' => $this->loan->client_id, 'product_id' => $this->product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => '2026-01-01', 'institution_id' => $this->institution->id]);
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function deposit(float $amount): SavingsTransaction
    {
        return app(SavingsService::class)->deposit($this->account, $amount, 'Cash', null, auth()->id());
    }

    public function test_interest_counts_each_day_on_the_balance_of_that_day(): void
    {
        $this->deposit(365000);
        $this->travelTo('2026-06-21');
        $this->deposit(365000);
        $this->travelTo('2026-06-30');

        // 365,000 for twenty days and 730,000 for ten, at 10% a year: 100 a day, then 200 a day.
        $this->post(route('savings.post_interest.post'), ['as_of_date' => '2026-06-30', 'first_day' => '2026-06-01'])->assertOk();
        $this->assertEquals(734000, $this->account->fresh()->balance);
        $this->assertJournal(['5000' => 4000, '2000' => -4000], 'savings_interest');

        // The next posting starts the day after, on the balance that includes the interest.
        $this->post(route('savings.post_interest.post'), ['as_of_date' => '2026-06-30']);
        $this->travelTo('2026-07-01');
        $this->post(route('savings.post_interest.post'), ['as_of_date' => '2026-07-01']);
        $this->assertEqualsWithDelta(734201.10, $this->account->fresh()->balance, 0.01);
    }

    public function test_interest_ignores_money_that_only_passed_through(): void
    {
        $this->travelTo('2026-06-29');
        $this->deposit(3650000);
        $this->travelTo('2026-06-30');

        $this->post(route('savings.post_interest.post'), ['as_of_date' => '2026-06-30']);

        $this->assertEquals(3652000, $this->account->fresh()->balance); // two days, not thirty
    }

    public function test_savings_pay_a_loan_without_cash_and_the_reversal_gives_the_money_back(): void
    {
        $this->deposit(200000);

        $this->post(route('savings.pay_loan', $this->account), ['loan_id' => $this->loan->id, 'amount' => 130000])->assertSessionHasNoErrors();
        $this->assertEquals(70000, $this->account->fresh()->balance);
        $this->assertEquals(260000, $this->loan->fresh()->outstandingBalance);
        $this->assertJournal(['2000' => 130000, '1500' => -100000, '4000' => -30000], 'loan_repayment');

        app(RepaymentService::class)->reverse($this->loan->repayments()->sole(), 'Wrong account', auth()->id());
        $this->assertEquals(200000, $this->account->fresh()->balance);
        $this->assertEquals(390000, $this->loan->fresh()->outstandingBalance);

        $this->post(route('savings.pay_loan', $this->account), ['loan_id' => $this->loan->id, 'amount' => 300000])->assertSessionHasErrors('amount');
        $stranger = $this->createDisbursedLoan($this->institution, ['product_id' => $this->loan->product_id]);
        $this->post(route('savings.pay_loan', $this->account), ['loan_id' => $stranger->id, 'amount' => 1000])->assertSessionHasErrors('amount');
        $this->assertEquals(200000, $this->account->fresh()->balance);
    }

    public function test_a_deposit_is_reversed_once_and_only_while_the_money_is_there(): void
    {
        $deposit = $this->deposit(50000);
        $url = route('savings.reverse', $deposit);

        $this->post($url, ['reversal_reason' => 'Wrong account'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->account->fresh()->balance);
        $this->assertJournal(['1000' => -50000, '2000' => 50000], 'savings_reversal');
        $this->post($url, ['reversal_reason' => 'Wrong account'])->assertSessionHasErrors('amount');

        $spent = $this->deposit(50000);
        $this->post(route('savings.withdraw', $this->account), ['amount' => 40000])->assertSessionHasNoErrors();
        $this->post(route('savings.reverse', $spent), ['reversal_reason' => 'Wrong account'])->assertSessionHasErrors('amount');
        $this->assertEquals(10000, $this->account->fresh()->balance);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('savings.reverse', $spent), ['reversal_reason' => 'Wrong account'])->assertForbidden();
    }

    public function test_held_savings_cannot_be_taken_out(): void
    {
        $this->deposit(100000);
        $this->post(route('savings.hold', $this->account), ['held_amount' => 60000, 'held_reason' => 'Security for a loan'])->assertSessionHasNoErrors();

        $this->post(route('savings.withdraw', $this->account), ['amount' => 50000])->assertSessionHasErrors('amount');
        $this->post(route('savings.close', $this->account), ['payment_method' => 'Cash'])->assertSessionHasErrors('amount');
        $this->post(route('savings.withdraw', $this->account), ['amount' => 40000])->assertSessionHasNoErrors();
        $this->post(route('savings.pay_loan', $this->account), ['loan_id' => $this->loan->id, 'amount' => 60000])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->account->fresh()->balance);
    }

    public function test_an_account_falls_asleep_without_client_movements_and_wakes_with_one(): void
    {
        $this->deposit(100000);
        $this->travelTo('2026-10-01');
        // Interest is the institution's doing: it does not keep the account awake.
        app(SavingsService::class)->postInterest($this->product, now()->toImmutable()->startOfDay(), null, auth()->id());

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertTrue($this->account->fresh()->is_dormant);
        $this->get(route('compliance.dormant'))->assertViewHas('accounts', fn ($accounts) => $accounts->count() === 1);

        $this->deposit(1000);
        $this->assertFalse($this->account->fresh()->is_dormant);
        $this->artisan('portfolio:maintenance');
        $this->assertFalse($this->account->fresh()->is_dormant);
    }

    public function test_large_cash_is_reported_even_when_it_was_split_on_one_day(): void
    {
        $this->deposit(6000000);
        $this->deposit(5000000);
        $this->travelTo('2026-06-02');
        $this->deposit(6000000);

        $rows = $this->get(route('compliance.ctr', ['from' => '2026-06-01', 'to' => '2026-06-30']))->assertOk()->viewData('rows');

        $this->assertCount(1, $rows);
        $this->assertSame(['01/06/2026', 'Cash', '11,000,000.00'], [$rows[0][0], $rows[0][3], $rows[0][4]]);
        $this->assertStringContainsString('2 transactions', $rows[0][2]);
    }
}
