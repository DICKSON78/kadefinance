<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\BaseRate;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\InterestPosting;
use App\Models\InterestTax;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Services\InterestTaxes;
use App\Services\LoanSchedules;
use App\Services\RepaymentService;
use App\Services\SavingsService;
use App\Support\DepositInterest;
use App\Support\Tenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Loans that follow a base rate, deposits by product, tax on interest, overdrafts, and charges that come round. */
class RatesAndDepositsTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    private function taxed(): void
    {
        InstitutionSetting::setValue($this->institution->id, InterestTaxes::SETTING, '10');
    }

    private function savingsProduct(array $attributes = []): SavingsProduct
    {
        return SavingsProduct::create(['name' => 'Akiba', 'code' => uniqid(), 'type' => 'savings', 'interest_rate' => 0, 'interest_posting_frequency' => 'monthly', 'institution_id' => $this->institution->id, 'is_active' => true, 'created_by' => $this->director->id, ...$attributes]);
    }

    private function account(float $balance = 0, array $product = [], array $attributes = []): SavingsAccount
    {
        $account = SavingsAccount::create([
            'account_no' => uniqid('ACC'), 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $this->savingsProduct($product)->id, 'balance' => 0, 'status' => 'Active',
            'opened_at' => now(), 'institution_id' => $this->institution->id, 'created_by' => $this->director->id, ...$attributes,
        ]);
        if ($balance > 0) {
            app(SavingsService::class)->deposit($account, $balance, 'Cash', null, $this->director->id);
        }

        return $account->refresh();
    }

    private function night(string $date): void
    {
        $this->travelTo($date.' 01:00:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
    }

    private function balance(string $code): float
    {
        return $this->accountBalance($this->institution, $code);
    }

    private function assertBooksBalance(): void
    {
        foreach (JournalEntry::withoutGlobalScopes()->with(['lines' => fn ($query) => $query->withoutGlobalScopes()])->get() as $entry) {
            $this->assertEqualsWithDelta($entry->lines->sum('debit'), $entry->lines->sum('credit'), 0.001, $entry->reference_type);
        }
    }

    /** 300,000 over three months from 1 July, 12% base + 12% a year: 2% a month. */
    private function followingLoan(array $product = []): Loan
    {
        $base = BaseRate::create(['institution_id' => $this->institution->id, 'name' => 'Policy rate']);
        $base->values()->create(['starts_on' => '2026-01-01', 'rate' => 12]);
        $product = $this->createLoanProduct($this->institution, ['code' => uniqid(), 'interest_method' => 'declining_balance', 'amortization_type' => 'equal_principal', 'base_rate_id' => $base->id, 'rate_margin' => 12, ...$product]);
        $loan = $this->createLoan($this->institution, [...$product->loanTerms(), 'product_id' => $product->id, 'status' => 'Disbursed', 'disbursed_amount' => 300000, 'disbursement_date' => '2026-07-01', 'created_by' => $this->director->id]);
        app(LoanSchedules::class)->build($loan, 300000, Carbon::parse('2026-07-01'));

        return $loan->refresh();
    }

    public function test_a_running_loan_takes_the_new_base_rate_from_its_day_and_keeps_interest_before_it(): void
    {
        $loan = $this->followingLoan();
        $this->assertEquals(2, $loan->interest_rate);
        $this->assertEquals([6000, 4000, 2000], $loan->schedules->pluck('interest')->map(fn ($interest) => (int) $interest)->all());

        $this->post(route('loans.base_rates.change', $loan->base_rate_id), ['starts_on' => '2026-08-01', 'rate' => 24])->assertSessionHasNoErrors();
        $this->night('2026-07-31');
        $this->assertEquals(2, $loan->refresh()->interest_rate);

        $this->night('2026-08-01');
        $loan->refresh()->load('schedules');
        $this->assertEquals(3, $loan->interest_rate);
        $this->assertEquals([6000, 6000, 3000], $loan->schedules->pluck('interest')->map(fn ($interest) => (int) $interest)->all());
        $this->assertEquals(300000, $loan->schedules->sum('principal'));
        $this->assertEquals(3, $loan->product->refresh()->interest_rate);

        // A payment of an earlier day is counted before the change, and the change is made again after it.
        app(RepaymentService::class)->record($loan, 106000, Carbon::parse('2026-07-20'), 'Cash', null, $this->director->id);
        $loan->refresh()->load('schedules');
        $this->assertEquals(3, $loan->interest_rate);
        $this->assertEquals([6000, 6000, 3000], $loan->schedules->pluck('interest')->map(fn ($interest) => (int) $interest)->all());

        $this->night('2026-08-02');
        $this->assertDatabaseCount('loan_adjustments', 1);
    }

    public function test_a_rate_that_changes_inside_a_period_counts_only_its_own_days(): void
    {
        $loan = $this->followingLoan(['interest_method' => 'flat', 'amortization_type' => 'equal_installments']);
        $loan->baseRate->values()->create(['starts_on' => '2026-07-16', 'rate' => 36]);
        $this->night('2026-07-16');

        // 6,000 a month before and 12,000 after: 15 of the 31 days at the old rate.
        $this->assertEquals([(int) round(2903 + 3097 * 2), 12000, 12000], $loan->refresh()->schedules->pluck('interest')->map(fn ($interest) => (int) $interest)->all());
    }

    public function test_a_base_rate_changes_only_ahead_and_only_by_those_who_set_products(): void
    {
        $this->post(route('loans.base_rates.store'), ['name' => 'Policy rate', 'rate' => 6])->assertSessionHasNoErrors();
        $rate = BaseRate::sole();
        $this->post(route('loans.base_rates.change', $rate), ['starts_on' => '2026-07-01', 'rate' => 7])->assertSessionHasErrorsIn('change', 'starts_on');
        $this->delete(route('loans.base_rates.forget', [$rate, $rate->values->first()]))->assertSessionHasErrors('general');
        $this->post(route('loans.products.store'), [
            'name' => 'Floating', 'interest_method' => 'declining_balance', 'min_amount' => 1000, 'max_amount' => 1000000, 'min_duration' => 1, 'max_duration' => 12, 'rate_frequency' => 'annually', 'base_rate_id' => $rate->id, 'rate_margin' => 10,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('loan_products', ['name' => 'Floating', 'interest_rate' => 16]);
        $this->get(route('loans.base_rates'))->assertOk()->assertSee('Policy rate');

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('loans.base_rates'))->assertForbidden();
        Tenant::clear();
        $other = $this->createStaff($this->createInstitution('OTH'), 'Director');
        $this->actingAs($other)->post(route('loans.base_rates.change', $rate), ['starts_on' => '2026-08-01', 'rate' => 7])->assertNotFound();
    }

    public function test_a_fee_on_every_installment_is_paid_with_it_and_is_fee_income(): void
    {
        $product = $this->createLoanProduct($this->institution, ['installment_fee' => 1000, 'installment_fee_pct' => 1]);
        $loan = $this->createLoan($this->institution, [...$product->loanTerms(), 'product_id' => $product->id, 'status' => 'Disbursed', 'disbursed_amount' => 300000, 'disbursement_date' => '2026-07-01']);
        app(LoanSchedules::class)->build($loan, 300000, Carbon::parse('2026-07-01'));

        $this->assertEquals([132300, 132300, 132300], $loan->schedules()->pluck('total')->map(fn ($total) => (int) $total)->all());
        $this->travelTo('2026-08-01');
        app(RepaymentService::class)->record($loan, 132300, today(), 'Cash', null, $this->director->id);
        $this->assertSame(-2300.0, $this->balance('4200'));
        $this->assertEquals(0, $loan->schedules()->first()->balance);
    }

    public function test_a_deposit_gets_the_rate_of_its_time_and_amount_and_less_when_it_ends_early(): void
    {
        $this->taxed();
        $product = $this->savingsProduct(['type' => 'fixed_deposit', 'interest_rate' => 5, 'min_days' => 90, 'early_cut' => 2, 'early_rate' => 'held']);
        $product->rateSteps()->createMany([['from_days' => 90, 'rate' => 6], ['from_days' => 180, 'rate' => 8], ['from_days' => 180, 'from_amount' => 1000000, 'rate' => 9], ['from_days' => 365, 'rate' => 10]]);
        $account = $this->account(1500000);
        $data = ['client_id' => $account->client_id, 'product_id' => $product->id, 'principal_amount' => 1000000, 'tenor_days' => 200, 'payment_method' => 'Savings', 'savings_account_id' => $account->id];

        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->post(route('savings.fixed_deposits.store'), [...$data, 'tenor_days' => 60])->assertSessionHasErrors('general');
        $this->post(route('savings.fixed_deposits.store'), [...$data, 'interest_rate' => 50])->assertSessionHasNoErrors();

        $deposit = FixedDeposit::sole();
        $this->assertEquals([9, 49315], [(float) $deposit->interest_rate, (int) $deposit->expected_interest]);
        $this->assertEquals(500000, $account->refresh()->balance);
        $this->assertJournal(['2000' => 1000000, '2100' => -1000000], 'fixed_deposit_open');
        $this->get(route('savings.fixed_deposits.show', $deposit))->assertOk();

        // Held 100 days: 6% for that time, less 2.
        $this->travelTo('2026-10-09 10:00:00');
        $this->post(route('savings.fixed_deposits.close', $deposit), ['payment_method' => 'Savings'])->assertSessionHasNoErrors();
        $this->assertJournal(['2100' => 1000000, '5000' => 10959, '2510' => -1096, '2000' => -1009863], 'fixed_deposit_close');
        $this->assertEquals(1509863, $account->refresh()->balance);
        $this->assertEquals([10959, 1096], [(int) InterestTax::sole()->interest, (int) InterestTax::sole()->tax]);
    }

    public function test_interest_grows_when_it_is_added_to_the_amount(): void
    {
        $this->assertEqualsWithDelta(30301, DepositInterest::earned(1000000, 12, Carbon::parse('2026-01-01'), Carbon::parse('2026-04-01'), 'monthly'), 0.01);
        $this->assertEqualsWithDelta(30000 + 1030000 * 0.12 * 10 / 365, DepositInterest::earned(1000000, 12, Carbon::parse('2026-01-01'), Carbon::parse('2026-04-11'), 'quarterly'), 0.01);
    }

    public function test_interest_paid_on_the_way_goes_to_savings_and_is_taken_back_when_the_end_is_early(): void
    {
        $this->taxed();
        $product = $this->savingsProduct(['type' => 'fixed_deposit', 'interest_rate' => 12, 'early_cut' => 12]);
        $account = $this->account(1000);
        $this->post(route('savings.fixed_deposits.store'), ['client_id' => $account->client_id, 'product_id' => $product->id, 'principal_amount' => 1000000, 'tenor_days' => 365, 'interest_every' => 'month', 'savings_account_id' => $account->id])->assertSessionHasNoErrors();

        $this->night('2026-07-31');
        $this->assertEquals(1000, $account->refresh()->balance);
        $this->night('2026-08-01');
        $this->night('2026-08-02');
        // 31 days at 12% is 10,192, less tax 1,019.
        $this->assertEquals(10173, $account->refresh()->balance);
        $this->assertJournal(['5000' => 10192, '2510' => -1019, '2000' => -9173], 'fixed_deposit_interest');

        $this->post(route('savings.fixed_deposits.close', FixedDeposit::sole()), ['payment_method' => 'Cash'])->assertSessionHas('success', 'Deposit closed. Pay the client TZS 989,808.');
        $this->assertSame(0.0, $this->balance('5000'));
        $this->assertSame(0.0, $this->balance('2100'));
        $this->assertBooksBalance();
    }

    public function test_what_happens_on_the_last_day_is_what_the_client_chose(): void
    {
        $this->taxed();
        $account = $this->account(1000);
        $open = fn (string $choice) => $this->post(route('savings.fixed_deposits.store'), ['client_id' => $account->client_id, 'principal_amount' => 1000000, 'interest_rate' => 7.3, 'tenor_days' => 100, 'at_maturity' => $choice, 'savings_account_id' => $account->id])->assertSessionHasNoErrors();
        foreach (['wait', 'savings', 'renew', 'renew_principal'] as $choice) {
            $open($choice);
        }
        $this->night('2026-10-09');

        // 20,000 interest each, 18,000 after tax.
        $this->assertSame(['Matured', 'Closed', 'Renewed', 'Renewed'], FixedDeposit::whereNull('renewed_from_id')->orderBy('id')->pluck('status')->all());
        $this->assertEquals([1018000, 1000000], FixedDeposit::whereNotNull('renewed_from_id')->orderBy('id')->pluck('principal_amount')->map(fn ($amount) => (int) $amount)->all());
        $this->assertEquals(1000 + 1018000 + 18000, $account->refresh()->balance);
        $this->assertSame(-3018000.0, $this->balance('2100'));
        $this->assertSame(-6000.0, $this->balance('2510'));

        $this->post(route('savings.fixed_deposits.store'), ['client_id' => $this->createClient($this->institution)->id, 'principal_amount' => 1000000, 'interest_rate' => 7, 'tenor_days' => 100, 'at_maturity' => 'savings', 'savings_account_id' => $account->id])->assertSessionHasErrors('general');
    }

    public function test_a_recurring_deposit_feeds_itself_from_savings_and_ends_there(): void
    {
        $account = $this->account(25000);
        $this->post(route('savings.recurring_deposits.store'), ['client_id' => $account->client_id, 'installment_amount' => 10000, 'total_installments' => 3, 'installment_frequency' => 'weekly', 'interest_rate' => 36.5, 'savings_account_id' => $account->id, 'auto_pay' => 1, 'at_maturity' => 'savings'])->assertSessionHasNoErrors();
        $deposit = RecurringDeposit::sole();
        $this->assertSame('2026-07-22', $deposit->maturity_date->toDateString());

        $this->night('2026-07-01');
        $this->night('2026-07-08');
        $this->night('2026-07-15');
        // Only 5,000 is left, so the third one waits until there is money.
        $this->assertEquals([20000, 5000], [(int) $deposit->refresh()->balance, (int) $account->refresh()->balance]);
        app(SavingsService::class)->deposit($account, 5000, 'Cash', null, $this->director->id);
        $this->night('2026-07-16');
        $this->assertEquals(30000, $deposit->refresh()->balance);

        // 21, 14 and 6 days at 0.1% a day.
        $this->night('2026-07-22');
        $this->assertSame('Closed', $deposit->refresh()->status);
        $this->assertEquals(30410, $account->refresh()->balance);
        $this->assertSame(0.0, $this->balance('2200'));
        $this->get(route('savings.recurring_deposits.show', $deposit))->assertOk();
    }

    public function test_savings_interest_comes_by_itself_after_the_month_with_its_tax_and_only_once(): void
    {
        $this->taxed();
        $target = $this->account();
        $account = $this->account(1000000, ['interest_rate' => 7.3, 'posts_itself' => true], ['client_id' => $target->client_id]);
        $this->post(route('savings.interest_to', $account), ['interest_to_id' => $target->id])->assertSessionHasNoErrors();
        $free = $this->account(1000000, ['interest_rate' => 7.3, 'posts_itself' => true]);
        $free->client->update(['is_tax_exempt' => true]);

        $this->night('2026-07-31');
        $this->assertDatabaseCount('interest_postings', 0);
        $this->night('2026-08-01');
        $this->night('2026-08-01');

        // 31 days at 200 a day.
        $this->assertEquals([1000000, 5580, 1006200], [(int) $account->refresh()->balance, (int) $target->refresh()->balance, (int) $free->refresh()->balance]);
        $this->assertSame(-620.0, $this->balance('2510'));
        $this->assertSame(12400.0, $this->balance('5000'));
        $this->assertSame(2, InterestPosting::count());
        $this->post(route('savings.interest_to', $account), ['interest_to_id' => $free->id])->assertSessionHasErrors('interest_to_id');
    }

    public function test_the_tax_of_a_month_is_handed_over_once(): void
    {
        $this->post(route('savings.interest_tax.rate'), ['rate' => 10])->assertSessionHasNoErrors();
        $account = $this->account(1000000, ['interest_rate' => 7.3]);
        $this->travelTo('2026-07-31 10:00:00');
        app(SavingsService::class)->postInterest($account->product, CarbonImmutable::today(), CarbonImmutable::parse('2026-07-01'), $this->director->id);

        $this->get(route('savings.interest_tax'))->assertOk()->assertSee('07 Aug 2026')->assertSee('620');
        $this->assertStringContainsString($account->account_no, $this->get(route('savings.interest_tax.csv', '2026-07'))->assertOk()->streamedContent());
        $pay = ['month' => '2026-07', 'payment_method' => 'Bank', 'paid_on' => '2026-07-31'];
        $this->actingAs($this->createStaff($this->institution, 'Accountant'))->post(route('savings.interest_tax.pay'), $pay)->assertSessionHasNoErrors();
        $this->assertJournal(['2510' => 620, '1100' => -620], 'interest_tax_payment');
        $this->post(route('savings.interest_tax.pay'), $pay)->assertSessionHasErrors('general');

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('savings.interest_tax'))->assertForbidden();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('savings.interest_tax'))->assertOk()->assertDontSee('Handed over');
    }

    public function test_an_overdraft_has_its_limit_its_interest_and_its_own_place_in_the_books(): void
    {
        $account = $this->account(10000, ['overdraft_max' => 100000, 'overdraft_rate' => 36.5]);
        $this->post(route('savings.withdraw', $account), ['amount' => 40000])->assertSessionHasErrors('amount');
        $this->post(route('savings.overdraft', $account), ['overdraft_limit' => 200000])->assertSessionHasErrors('overdraft_limit');
        $this->post(route('savings.overdraft', $account), ['overdraft_limit' => 50000])->assertSessionHasNoErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 40000])->assertSessionHasNoErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 30000])->assertSessionHasErrors('amount');
        $this->post(route('savings.close', $account), ['payment_method' => 'Cash'])->assertSessionHasErrors('amount');
        $this->get(route('savings.show', $account))->assertOk()->assertSee('May go below zero');

        $this->night('2026-07-02');
        $this->assertSame([30000.0, 0.0], [$this->balance('1530'), $this->balance('2000')]);

        $this->travelTo('2026-07-10 10:00:00');
        app(SavingsService::class)->postInterest($account->product, CarbonImmutable::today(), CarbonImmutable::parse('2026-07-01'), $this->director->id);
        $this->assertEquals(-30300, $account->refresh()->balance);
        $this->assertJournal(['2000' => 300, '4050' => -300], 'savings_overdraft_interest');

        app(SavingsService::class)->deposit($account, 50000, 'Cash', null, $this->director->id);
        $this->night('2026-07-11');
        $this->night('2026-07-12');
        $this->assertSame([0.0, -19700.0], [$this->balance('1530'), $this->balance('2000')]);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('savings.overdraft', $account), ['overdraft_limit' => 0])->assertForbidden();
    }

    private function charge(string $when, float $amount, array $attributes = []): Charge
    {
        $this->post(route('accounting.charges.store'), ['name' => ucfirst($when), 'code' => $when, 'charge_type' => 'flat', 'amount' => $amount, 'module' => 'savings', 'collection_type' => $when, 'is_active' => 1, 'due_day' => 5, ...$attributes])->assertSessionHasNoErrors();

        return Charge::where('code', strtoupper($when))->sole();
    }

    public function test_charges_come_round_once_a_period_and_wait_for_money(): void
    {
        $this->charge(Charge::MONTHLY, 2000);
        $rich = $this->account(10000);
        $poor = $this->account(500);

        $this->night('2026-07-04');
        $this->assertDatabaseCount('charge_applications', 0);
        $this->night('2026-07-05');
        $this->night('2026-07-06');
        $this->assertEquals([8000, 500], [(int) $rich->refresh()->balance, (int) $poor->refresh()->balance]);
        // The law allows no fee on an account that holds less than the fee.
        $this->assertSame(0, $poor->chargesDue()->count());
        $this->assertSame(-2000.0, $this->balance('4200'));

        // Held money cannot pay the fee, so it waits until there is other money.
        app(SavingsService::class)->deposit($poor, 3000, 'Cash', null, $this->director->id);
        $poor->refresh()->update(['held_amount' => 3000, 'held_reason' => 'Security']);
        $this->night('2026-08-05');
        $this->assertEquals([6000, 3500], [(int) $rich->refresh()->balance, (int) $poor->refresh()->balance]);
        $due = ChargeApplication::where('status', ChargeApplication::DUE)->sole();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('savings.charges.waive', $due), ['reason' => 'Asked nicely'])->assertForbidden();
        $this->actingAs($this->director)->post(route('savings.charges.waive', $due), ['reason' => 'A loyal client'])->assertSessionHasNoErrors();
        $this->night('2026-08-06');
        $this->assertEquals(3500, $poor->refresh()->balance);
    }

    public function test_a_withdrawal_and_a_new_account_carry_their_charge(): void
    {
        $this->charge(Charge::WITHDRAWAL, 1000);
        $this->charge(Charge::ACTIVATION, 3000);
        $product = $this->savingsProduct();
        $this->post(route('savings.store'), ['client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id])->assertSessionHasNoErrors();
        $account = SavingsAccount::sole();
        $this->post(route('savings.deposit', $account), ['amount' => 20000])->assertSessionHasNoErrors();
        $this->assertEquals(17000, $account->refresh()->balance);

        $this->post(route('savings.withdraw', $account), ['amount' => 16500])->assertSessionHasErrors('amount');
        $this->post(route('savings.withdraw', $account), ['amount' => 16000])->assertSessionHasNoErrors();
        $this->assertEquals(0, $account->refresh()->balance);
        $this->assertSame([-4000.0, 0.0], [$this->balance('4200'), $this->balance('2000')]);
    }

    public function test_savings_nobody_uses_pay_no_fee_and_then_wait_for_their_owner(): void
    {
        $this->post(route('accounting.charges.store'), ['name' => 'Asleep', 'code' => 'SLEEP', 'charge_type' => 'flat', 'amount' => 700, 'module' => 'savings', 'collection_type' => Charge::DORMANT, 'is_active' => 1])->assertSessionHasErrors('collection_type');
        $this->charge(Charge::MONTHLY, 700);
        $account = $this->account(1000, ['dormant_days' => 30, 'unclaimed_days' => 400]);
        $big = $this->account(50000, ['dormant_days' => 30, 'unclaimed_days' => 400]);

        $this->night('2026-08-05');
        $this->assertTrue($account->refresh()->is_dormant);
        $this->assertEquals(1000, $account->balance);
        $this->night('2026-09-05');
        $this->assertEquals(1000, $account->refresh()->balance);

        $this->night('2027-08-10');
        $this->assertSame('Unclaimed', $big->refresh()->status);
        $left = (float) $big->unclaimed_amount;
        $this->assertGreaterThan(0, $left);
        $this->assertSame(-$left - (float) $account->refresh()->unclaimed_amount, $this->balance('2390'));
        $this->get(route('savings.show', $big))->assertOk()->assertSee('Give back to the owner');

        // Nobody gives such money back alone.
        $this->post(route('savings.give_back', $big))->assertSessionHasErrors('general');
        $accountant = $this->createStaff($this->institution, 'Accountant');
        $this->post(route('savings.give_back', $big))->assertSessionHasNoErrors();
        $this->assertSame('Unclaimed', $big->refresh()->status);
        $this->actingAs($accountant)->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasNoErrors();
        $this->assertEquals([$left, 'Active', -(float) $account->unclaimed_amount], [(float) $big->refresh()->balance, $big->status, $this->balance('2390')]);
        $this->assertBooksBalance();
    }

    public function test_the_forms_open_with_their_new_fields(): void
    {
        $product = $this->savingsProduct(['type' => 'fixed_deposit']);
        $this->put(route('savings.products.update', $product), ['name' => 'Fixed', 'type' => 'fixed_deposit', 'interest_rate' => 5, 'steps' => [['from_days' => 90, 'from_amount' => 0, 'rate' => 6], ['from_days' => '', 'from_amount' => '', 'rate' => '']]])->assertSessionHasNoErrors();
        $this->assertSame(1, $product->rateSteps()->count());
        foreach ([route('savings.products.edit', $product), route('savings.products.show', $product), route('savings.fixed_deposits.create'), route('savings.recurring_deposits.create'), route('accounting.charges'), route('loans.products.create'), route('savings.products.create')] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
