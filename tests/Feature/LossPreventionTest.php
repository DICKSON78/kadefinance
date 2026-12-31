<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\ClientRefund;
use App\Models\Collateral;
use App\Models\CollateralSale;
use App\Models\CollateralShortfall;
use App\Models\CollateralType;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanGuarantee;
use App\Models\LoanProduct;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Services\ClientRefunds;
use App\Services\CollateralCover;
use App\Services\LendingLimits;
use App\Services\RepaymentService;
use App\Services\SavingsService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Limits on lending, collateral that must cover the loan, savings held behind it, and money to give back. */
class LossPreventionTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-10 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->client = $this->createClient($this->institution);
        $this->actingAs($this->director);
    }

    private function product(array $attributes = []): LoanProduct
    {
        return $this->createLoanProduct($this->institution, ['code' => uniqid(), ...$attributes]);
    }

    private function pending(array $product = [], array $attributes = []): Loan
    {
        return $this->createLoan($this->institution, ['product_id' => $this->product($product)->id, 'client_id' => $this->client->id, ...$attributes]);
    }

    /** Paid out on 10 June: 130,000 due on 10 July, 10 August and 10 September. */
    private function running(array $product = [], array $attributes = []): Loan
    {
        return $this->createDisbursedLoan($this->institution, ['product_id' => $this->product($product)->id, 'client_id' => $this->client->id, ...$attributes]);
    }

    private function item(Loan $loan, float $value, array $attributes = []): Collateral
    {
        $type = CollateralType::firstOrCreate(['code' => 'GOLD-T'], ['name' => 'Gold', 'is_active' => true]);

        return Collateral::create(['loan_id' => $loan->id, 'collateral_type_id' => $type->id, 'description' => 'Gold chain', 'value' => $value, 'valuation_date' => '2026-07-01', 'status' => 'Active', 'institution_id' => $this->institution->id, ...$attributes]);
    }

    private function account(float $balance, ?Client $owner = null): SavingsAccount
    {
        $product = SavingsProduct::firstOrCreate(['code' => 'ORD', 'institution_id' => $this->institution->id], ['name' => 'Ordinary', 'type' => 'savings', 'interest_rate' => 0, 'days_in_year' => '365', 'is_active' => true]);
        $account = SavingsAccount::create(['account_no' => 'ACC-'.uniqid(), 'client_id' => ($owner ?? $this->client)->id, 'product_id' => $product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => '2026-01-01', 'institution_id' => $this->institution->id]);
        app(SavingsService::class)->deposit($account, $balance, 'Cash', null, $this->director->id);

        return $account->refresh();
    }

    private function approve(Loan $loan, array $data = []): TestResponse
    {
        return $this->post(route('loans.approve', $loan), $data);
    }

    private function hold(Loan $loan, SavingsAccount $account, float $amount): LoanGuarantee
    {
        $this->post(route('loans.guarantees.store', $loan), ['savings_account_id' => $account->id, 'amount' => $amount])->assertSessionHasNoErrors();

        return LoanGuarantee::latest('id')->first();
    }

    private function sell(Collateral $item, Loan $loan, float $price, float $costs = 0): TestResponse
    {
        return $this->post(route('loans.collaterals.sell', [$loan, $item]), ['sold_on' => '2026-07-10', 'price' => $price, 'costs' => $costs, 'payment_method' => 'Bank', 'reason' => 'Not paid']);
    }

    private function assertBooksBalance(): void
    {
        $this->assertEqualsWithDelta(0, \DB::table('journal_entry_lines')->sum(\DB::raw('debit - credit')), 0.001);
    }

    public function test_a_borrower_cannot_owe_more_than_the_limit_on_all_loans_together(): void
    {
        $this->running();
        $this->post(route('loans.limits.update'), ['client_limit' => 500000, 'cure_days' => 7, 'notice_days' => 14, 'recovery_costs' => 'The borrower pays them.', 'types' => []])->assertSessionHasNoErrors();
        $loan = $this->pending();

        $this->approve($loan)->assertSessionHasErrors('general');
        $this->assertSame('Pending', $loan->fresh()->status);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('The borrower may owe TZS 500,000 at most');

        // A limit of their own goes before the limit of everyone.
        $this->client->update(['loan_limit' => 600000]);
        $this->approve($loan)->assertSessionHasNoErrors();
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_only_a_director_who_writes_why_may_go_above_a_limit(): void
    {
        $this->client->update(['loan_limit' => 100000]);
        $loan = $this->pending();

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('loans.approve', $loan), ['approval_note' => 'I know them']);
        $this->assertSame('Pending', $loan->fresh()->status);

        $this->actingAs($this->director)->approve($loan, ['approval_note' => 'Contract with the council seen'])->assertSessionHasNoErrors();
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_the_limits_are_checked_again_on_the_day_of_the_payout(): void
    {
        $loan = $this->pending();
        $this->approve($loan)->assertSessionHasNoErrors();
        $this->client->update(['loan_limit' => 100000]);

        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', ...$this->toBank()])->assertSessionHasErrors('general');
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_a_product_can_ask_for_a_rest_between_two_loans(): void
    {
        $product = $this->product(['cooling_days' => 14]);
        $this->createLoan($this->institution, ['product_id' => $product->id, 'client_id' => $this->client->id, 'status' => 'Paid', 'closed_date' => '2026-07-01']);
        $loan = $this->createLoan($this->institution, ['product_id' => $product->id, 'client_id' => $this->client->id]);

        $this->approve($loan)->assertSessionHasErrors(['general' => 'The last loan of this kind was cleared on 01 Jul 2026. The next one can start on 15 Jul 2026. Write a reason to approve it anyway.']);
        $this->travelTo('2026-07-15');
        $this->approve($loan)->assertSessionHasNoErrors();
    }

    #[DataProvider('loansThatStandAlone')]
    public function test_a_loan_that_stands_alone_blocks_others(bool $runningAlone, bool $newAlone, bool $isAllowed): void
    {
        $this->running(['is_only_loan' => $runningAlone]);
        $loan = $this->pending(['is_only_loan' => $newAlone]);

        $this->approve($loan);

        $this->assertSame($isAllowed ? 'Approved' : 'Pending', $loan->fresh()->status);
    }

    /** @return array<string, array{bool, bool, bool}> */
    public static function loansThatStandAlone(): array
    {
        return ['the running one' => [true, false, false], 'the new one' => [false, true, false], 'neither' => [false, false, true]];
    }

    public function test_the_first_loan_is_small_and_later_ones_may_grow(): void
    {
        $product = ['cycle_limits' => [200000, 400000]];
        $this->approve($this->pending($product))->assertSessionHasErrors('general');

        $this->pending([], ['status' => 'Paid', 'closed_date' => '2026-01-01']);
        $this->approve($this->pending($product))->assertSessionHasNoErrors();
    }

    public function test_collateral_counts_in_part_and_only_while_its_value_is_fresh(): void
    {
        $loan = $this->pending(['min_cover' => 100]);
        $item = $this->item($loan, 400000);
        app(LendingLimits::class)->save($this->institution, ['types' => [$item->collateral_type_id => ['share' => 70, 'days' => 30]]]);

        $this->approve($loan)->assertSessionHasErrors(['general' => 'The collateral counts for TZS 280,000, and TZS 300,000 is needed. TZS 20,000 is missing. Write a reason to approve it anyway.']);

        $this->post(route('loans.collaterals.revalue', $item), ['value' => 500000, 'valued_on' => '2026-07-10', 'valued_by' => 'Mlimani Gold'])->assertSessionHasNoErrors();
        $this->assertEquals([400000, 500000], $item->valuations()->orderBy('id')->pluck('value')->all());
        $this->assertSame(350000.0, app(CollateralCover::class)->cover($loan));

        $this->travelTo('2026-08-10');
        $this->assertSame(0.0, app(CollateralCover::class)->cover($loan));
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Value too old');
    }

    public function test_an_item_behind_two_loans_covers_the_older_one_first(): void
    {
        $old = $this->running(['min_cover' => 100]);
        $item = $this->item($old, 500000);
        $new = $this->pending(['min_cover' => 100]);

        $this->post(route('loans.collaterals.share', $new), ['collateral_id' => $item->id])->assertSessionHasNoErrors();

        $cover = app(CollateralCover::class);
        $this->assertSame(500000.0, $cover->cover($old));
        $this->assertSame(200000.0, $cover->cover($new));
        $this->approve($new)->assertSessionHasErrors('general');
    }

    public function test_a_fall_in_value_opens_a_shortfall_which_ends_when_it_is_made_good(): void
    {
        $loan = $this->running(['min_cover' => 100]);
        $item = $this->item($loan, 300000);

        $this->post(route('loans.collaterals.revalue', $item), ['value' => 250000, 'valued_on' => '2026-07-10'])->assertSessionHasNoErrors();
        $shortfall = CollateralShortfall::sole();
        $this->assertSame([50000.0, '2026-07-17'], [(float) $shortfall->amount, $shortfall->cure_by->toDateString()]);
        $this->get(route('loans.collaterals'))->assertOk()->assertSee('Loans that are not covered')->assertSee($loan->loan_no);
        $this->sell($item, $loan, 250000)->assertSessionHasErrors('general');

        app(RepaymentService::class)->record($loan, 130000, today(), 'Bank', null, $this->director->id);
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertNotNull($shortfall->fresh()->cured_on);
    }

    public function test_the_nightly_run_finds_loans_that_lost_their_cover(): void
    {
        $loan = $this->running(['min_cover' => 150]);
        $this->item($loan, 300000);

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame(150000.0, (float) CollateralShortfall::sole()->amount);
    }

    public function test_a_sale_pays_its_costs_then_the_loan_and_the_rest_is_the_borrowers(): void
    {
        $loan = $this->running();
        $item = $this->item($loan, 900000);
        $this->travelTo('2026-07-20');
        $owed = app(RepaymentService::class)->payoffAmount($loan, today());

        $this->sell($item, $loan, 800000, 50000)->assertSessionHasNoErrors();

        $sale = CollateralSale::sole();
        $this->assertSame('Paid', $loan->fresh()->status);
        $this->assertSame('Sold', $item->fresh()->status);
        $this->assertSame(750000.0, (float) $sale->to_loan + (float) $sale->surplus);
        $this->assertLessThanOrEqual($owed, (float) $sale->to_loan);
        $this->assertSame((float) $sale->surplus, app(ClientRefunds::class)->owed($loan));
        $this->assertSame(-(float) $sale->surplus, $this->accountBalance($this->institution, '2300'));
        $this->get(route('loans.refunds'))->assertOk()->assertSee($loan->loan_no);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('belongs to the borrower')->assertSee('Sold for TZS 800,000');
        $this->assertBooksBalance();
    }

    public function test_a_reversed_sale_brings_back_the_loan_and_the_item(): void
    {
        $loan = $this->running();
        $item = $this->item($loan, 900000);
        $this->travelTo('2026-07-20');
        $this->sell($item, $loan, 800000);
        $sale = CollateralSale::sole();

        $this->post(route('loans.refunds.store', $loan), ['amount' => $sale->surplus, 'paid_on' => '2026-07-20', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->post(route('loans.collateral_sales.reverse', $sale), ['reason' => 'Buyer did not pay'])->assertSessionHasErrors('general');
        $this->post(route('loans.refunds.reverse', ClientRefund::sole()), ['reason' => 'Buyer did not pay'])->assertSessionHasNoErrors();
        $this->post(route('loans.collateral_sales.reverse', $sale), ['reason' => 'Buyer did not pay'])->assertSessionHasNoErrors();

        $this->assertSame('Active', $item->fresh()->status);
        $this->assertTrue($loan->fresh()->isActive());
        $this->assertSame(300000.0, $loan->fresh()->outstanding_principal);
        $this->assertSame(0.0, $this->accountBalance($this->institution, '2300'));
        $this->assertBooksBalance();
    }

    public function test_collateral_of_a_written_off_loan_is_sold_as_a_recovery(): void
    {
        $loan = $this->running();
        $item = $this->item($loan, 200000);
        $this->post(route('loans.writeoff', $loan), ['reason' => 'Moved away'])->assertSessionHasNoErrors();

        $this->sell($item, $loan, 200000)->assertSessionHasNoErrors();

        $this->assertSame('Written_Off', $loan->fresh()->status);
        $this->assertSame(-200000.0, $this->accountBalance($this->institution, '4650'));
    }

    public function test_a_product_can_require_savings_of_the_borrower_and_of_guarantors(): void
    {
        $loan = $this->pending(['own_savings_pct' => 10, 'guaranteed_pct' => 30]);
        $this->approve($loan)->assertSessionHasErrors('general');

        $this->hold($loan, $this->account(50000), 30000);
        $this->approve($loan)->assertSessionHasErrors(['general' => 'TZS 90,000 of the savings of the borrower and guarantors must be held, and TZS 30,000 is. Write a reason to approve it anyway.']);

        $this->hold($loan, $this->account(100000, $this->createClient($this->institution)), 60000);
        $this->approve($loan)->assertSessionHasNoErrors();
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_held_savings_stay_until_the_loan_is_repaid(): void
    {
        $loan = $this->running();
        $account = $this->account(100000);
        $this->hold($loan, $account, 90000);

        $this->post(route('savings.withdraw', $account), ['amount' => 20000, 'payment_method' => 'Bank', 'reference' => 'B1'])->assertSessionHasErrors('amount');
        $this->assertSame(100000.0, (float) $account->fresh()->balance);
        $this->post(route('savings.close', $account), ['payment_method' => 'Bank', 'reference' => 'B1'])->assertSessionHasErrors('amount');
        $this->assertSame('Active', $account->fresh()->status);
        $this->post(route('loans.guarantees.store', $loan), ['savings_account_id' => $account->id, 'amount' => 20000])->assertSessionHasErrors('general');
        $this->get(route('savings.show', $account))->assertOk()->assertSee('Behind loans');

        // A third of the principal is repaid, so a third of the savings is free.
        app(RepaymentService::class)->record($loan, 130000, today(), 'Bank', null, $this->director->id);
        $this->assertSame(60000.0, $account->fresh()->guaranteed());
        $this->post(route('savings.withdraw', $account), ['amount' => 40000, 'payment_method' => 'Bank', 'reference' => 'B1'])->assertSessionHasNoErrors();
        $this->assertSame(60000.0, (float) $account->fresh()->balance);
    }

    public function test_held_savings_pay_what_is_late_and_come_back_when_the_payment_is_reversed(): void
    {
        $loan = $this->running();
        $account = $this->account(200000, $this->createClient($this->institution));
        $guarantee = $this->hold($loan, $account, 200000);
        $this->post(route('loans.guarantees.take', $guarantee), ['amount' => 50000])->assertSessionHasErrors('general');

        $this->travelTo('2026-07-20');
        $this->post(route('loans.guarantees.release', $guarantee))->assertSessionHasErrors('general');
        $this->post(route('loans.guarantees.take', $guarantee), ['amount' => 140000])->assertSessionHasErrors('general');
        $this->post(route('loans.guarantees.take', $guarantee), ['amount' => 130000])->assertSessionHasNoErrors();

        $this->assertSame(70000.0, (float) $account->fresh()->balance);
        $this->assertSame(200000.0, $loan->fresh()->outstanding_principal);
        $this->assertSame(-70000.0, $this->accountBalance($this->institution, '2000'));

        app(RepaymentService::class)->reverse($loan->repayments()->sole(), 'Wrong loan', $this->director->id);
        $this->assertSame(200000.0, (float) $account->fresh()->balance);
        $this->assertSame(300000.0, $loan->fresh()->outstanding_principal);
        $this->assertSame(200000.0, $guarantee->fresh()->left());
        $this->assertBooksBalance();
    }

    public function test_money_paid_above_the_loan_is_given_back_once_into_savings(): void
    {
        $loan = $this->running();
        $payoff = app(RepaymentService::class)->payoffAmount($loan, today());
        app(RepaymentService::class)->record($loan, $payoff + 25000, today(), 'Mobile_Money', null, $this->director->id, allowExcess: true);
        $account = $this->account(1000);
        $data = ['amount' => 25000, 'paid_on' => '2026-07-10', 'payment_method' => 'Savings', 'savings_account_id' => $account->id];

        $this->post(route('loans.refunds.store', $loan), [...$data, 'amount' => 25001])->assertSessionHasErrors('general');
        $this->post(route('loans.refunds.store', $loan), $data)->assertSessionHasNoErrors();
        $this->post(route('loans.refunds.store', $loan), $data)->assertSessionHasErrors('general');

        $this->assertSame(26000.0, (float) $account->fresh()->balance);
        $this->assertJournal(['2300' => 25000, '2000' => -25000], 'client_refund');
        $this->assertSame(0.0, $this->accountBalance($this->institution, '2300'));

        $this->post(route('loans.refunds.reverse', ClientRefund::sole()), ['reason' => 'Wrong account'])->assertSessionHasNoErrors();
        $this->assertSame(1000.0, (float) $account->fresh()->balance);
        $this->assertSame(25000.0, app(ClientRefunds::class)->owed($loan));
        $this->assertBooksBalance();
    }

    public function test_a_refund_never_goes_into_the_savings_of_somebody_else(): void
    {
        $loan = $this->running();
        $payoff = app(RepaymentService::class)->payoffAmount($loan, today());
        app(RepaymentService::class)->record($loan, $payoff + 25000, today(), 'Mobile_Money', null, $this->director->id, allowExcess: true);
        $other = $this->account(1000, $this->createClient($this->institution));

        $this->post(route('loans.refunds.store', $loan), ['amount' => 25000, 'paid_on' => '2026-07-10', 'payment_method' => 'Savings', 'savings_account_id' => $other->id])->assertSessionHasErrors('general');
        $this->assertSame(1000.0, (float) $other->fresh()->balance);
    }

    public function test_the_product_form_keeps_the_lending_rules(): void
    {
        $product = $this->product();
        $this->get(route('loans.products.edit', $product))->assertOk()->assertSee('cycle_limits[0]', false);

        $this->put(route('loans.products.update', $product), [...$product->only(['name', 'code', 'interest_rate', 'rate_frequency', 'interest_method', 'repayment_frequency']), 'is_active' => 1,
            'min_amount' => 1000, 'max_amount' => 900000, 'min_duration' => 1, 'max_duration' => 12,
            'min_cover' => 120, 'own_savings_pct' => 10, 'guaranteed_pct' => 20, 'cooling_days' => 7, 'is_only_loan' => 1, 'cycle_limits' => ['200000', '400000', '', '', '']])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertEquals([120, 10, 20, 7, true, [200000, 400000]], [$product->min_cover, $product->own_savings_pct, $product->guaranteed_pct, $product->cooling_days, $product->is_only_loan, $product->cycle_limits]);
        $this->get(route('loans.products.show', $product))->assertOk()->assertSee('120% of the principal')->assertSee('200,000, then 400,000');
    }

    public function test_roles_without_the_right_cannot_change_limits_or_sell(): void
    {
        $loan = $this->running();
        $item = $this->item($loan, 300000);
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));

        $this->get(route('loans.limits'))->assertForbidden();
        $this->post(route('loans.limits.update'), ['client_limit' => 1, 'cure_days' => 7])->assertForbidden();
        $this->sell($item, $loan, 300000)->assertForbidden();
        $this->get(route('loans.show', $loan))->assertOk();
    }

    public function test_another_institution_cannot_reach_any_of_it(): void
    {
        $loan = $this->running();
        $item = $this->item($loan, 300000);
        $account = $this->account(50000);
        $guarantee = $this->hold($loan, $account, 10000);

        Tenant::clear();
        $other = $this->createInstitution('OTH');
        $this->actingAs($this->createStaff($other, 'Director'));
        $theirs = $this->createLoan($other);

        $this->post(route('loans.collaterals.revalue', $item), ['value' => 1, 'valued_on' => '2026-07-10'])->assertNotFound();
        $this->sell($item, $loan, 300000)->assertNotFound();
        $this->post(route('loans.guarantees.release', $guarantee))->assertNotFound();
        $this->post(route('loans.guarantees.store', $theirs), ['savings_account_id' => $account->id, 'amount' => 1000])->assertSessionHasErrors('savings_account_id');
        $this->post(route('loans.collaterals.share', $theirs), ['collateral_id' => $item->id])->assertSessionHasErrors('collateral_id');
        $this->get(route('loans.refunds'))->assertOk()->assertDontSee($loan->loan_no);
    }
}
