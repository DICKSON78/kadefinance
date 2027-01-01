<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Charge;
use App\Models\Coa;
use App\Models\Collection;
use App\Models\Expense;
use App\Models\Institution;
use App\Models\InsuranceClaim;
use App\Models\Insurer;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\Role;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ModuleGapsTest extends TestCase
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

    private function charge(array $attributes = []): Charge
    {
        return Charge::create([
            'name' => 'Form', 'code' => 'FORM', 'charge_type' => 'flat', 'amount' => 5000, 'percentage' => 0, 'module' => 'loan',
            'collection_type' => Charge::AT_PAYOUT, 'is_active' => true, 'institution_id' => $this->institution->id, ...$attributes,
        ]);
    }

    private function savings(array $product = [], array $account = []): SavingsAccount
    {
        $product = SavingsProduct::create(['name' => 'Akiba', 'code' => 'SAV', 'interest_rate' => 5, 'is_active' => true, 'institution_id' => $this->institution->id, ...$product]);

        return SavingsAccount::create([
            'account_no' => 'SA-1', 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id,
            'balance' => 100000, 'interest_rate' => 5, 'status' => 'Active', 'opened_at' => '2026-06-01', 'institution_id' => $this->institution->id, ...$account,
        ]);
    }

    private function balance(string $code): float
    {
        $lines = Coa::where('code', $code)->sole()->journalLines()->get();

        return (float) $lines->sum('debit') - (float) $lines->sum('credit');
    }

    /** Applied, approved and paid out through the screens, with a 2% insurance fee. */
    private function payOutLoan(?Insurer $insurer = null): Loan
    {
        $product = $this->createLoanProduct($this->institution, [
            'min_amount' => 1000, 'max_amount' => 5000000, 'min_duration' => 1, 'max_duration' => 12, 'duration_unit' => 'months',
            'insurance_pct' => 2, 'processing_fee_pct' => 1, 'insurer_id' => $insurer?->id,
        ]);
        $this->post(route('loans.store'), [
            'client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id, 'applied_amount' => 300000, 'tenor' => 3,
            'application_date' => '2026-06-20', 'payout_method' => 'Cash', 'purpose' => 'Stock', 'agrees_to_cover' => 1,
        ])->assertSessionHasNoErrors();
        $loan = Loan::latest('id')->first();
        $this->post(route('loans.approve', $loan))->assertSessionHasNoErrors();
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-06-20', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();

        return $loan->fresh();
    }

    public function test_payout_charge_is_kept_back_from_the_loan(): void
    {
        $this->charge();
        $this->charge(['name' => 'Visit', 'code' => 'VISIT', 'collection_type' => Charge::ON_REQUEST]);

        $loan = $this->payOutLoan();

        $this->assertEquals(5000, $loan->other_fees);
        $this->assertJournal(['1500' => 300000, '1000' => -286000, '4200' => -8000, '4300' => -6000], 'loan_disbursement');
        $this->get(route('loans.show', $loan))->assertSee('286,000')->assertSee('Visit');
    }

    public function test_staff_add_a_charge_to_a_loan_and_to_savings(): void
    {
        $visit = $this->charge(['collection_type' => Charge::ON_REQUEST, 'module' => 'both']);
        $loan = $this->createDisbursedLoan($this->institution);
        $savings = $this->savings();

        $this->post(route('charges.apply'), ['charge_id' => $visit->id, 'loan_id' => $loan->id, 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->post(route('charges.apply'), ['charge_id' => $visit->id, 'savings_account_id' => $savings->id])->assertSessionHasNoErrors();

        $this->assertEquals(5000, $this->balance('1100'));
        $this->assertEquals(5000, $this->balance('2000'));
        $this->assertEquals(-10000, $this->balance('4200'));
        $this->assertEquals(95000, $savings->fresh()->balance);
    }

    public function test_locked_in_savings_cannot_be_taken_out_or_closed(): void
    {
        $savings = $this->savings(['lock_in_period_days' => 30]);

        $this->post(route('savings.withdraw', $savings), ['amount' => 1000, 'payment_method' => 'Cash'])->assertSessionHasErrors('amount');
        $this->post(route('savings.close', $savings), ['payment_method' => 'Cash'])->assertSessionHasErrors('amount');
        $this->assertEquals(100000, $savings->fresh()->balance);

        $this->travelTo('2026-07-02');
        $this->post(route('savings.close', $savings), ['payment_method' => 'Mobile_Money', 'reference' => 'MP1'])->assertSessionHasNoErrors();

        $this->assertSame('Closed', $savings->fresh()->status);
        // With the interest of the days since the account opened.
        $this->assertEqualsWithDelta(-100424.66, $this->balance('1400'), 0.01);
        $this->get(route('savings.show', $savings))->assertOk()->assertDontSee('depositModal');
    }

    public function test_savings_statement_opens_with_the_balance_before_the_period(): void
    {
        $savings = $this->savings(account: ['balance' => 0]);
        $this->travelTo('2026-05-10');
        $this->post(route('savings.deposit', $savings), ['amount' => 40000, 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->travelTo('2026-06-10');
        $this->post(route('savings.deposit', $savings), ['amount' => 10000, 'payment_method' => 'Cash'])->assertSessionHasNoErrors();

        $this->get(route('savings.transactions', ['account' => $savings, 'from' => '2026-06-01', 'to' => '2026-06-30']))
            ->assertViewHas('opening', 40000.0)->assertViewHas('transactions', fn ($rows) => $rows->count() === 1)->assertSee('50,000');
    }

    public function test_late_loan_is_followed_up_until_the_promise_is_kept(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $loan->schedules()->first()->update(['due_date' => '2026-06-10']);

        $this->get(route('loans.late'))->assertViewHas('totals', fn ($totals) => $totals['loans'] === 1 && $totals['amount'] == 130000 && $totals['not_contacted'] === 1);
        $this->post(route('loans.follow_ups.store', $loan), [
            'strategy' => 'Call', 'last_action_note' => 'Will pay on Friday', 'promise_date' => '2026-06-25', 'promise_amount' => 50000,
        ])->assertSessionHasNoErrors();
        $this->assertSame(10, Collection::sole()->days_overdue);
        $this->get(route('loans.late'))->assertSee('Waiting');

        $this->travelTo('2026-06-26');
        $this->get(route('loans.late', ['show' => 'broken']))->assertSee($loan->loan_no);

        app(RepaymentService::class)->record($loan->fresh(), 50000, '2026-06-25', 'Cash');
        $this->get(route('loans.late', ['show' => 'broken']))->assertDontSee($loan->loan_no);
        $this->get(route('loans.show', $loan))->assertSee('Promise kept');
    }

    public function test_expense_is_posted_and_reversed(): void
    {
        $rent = Coa::where('code', '5300')->sole();
        $this->post(route('accounting.expenses.store'), [
            'coa_id' => $rent->id, 'amount' => 200000, 'description' => 'June rent', 'expense_date' => '2026-06-20', 'payment_method' => 'Bank',
        ])->assertSessionHasNoErrors();
        $this->assertJournal(['5300' => 200000, '1100' => -200000], 'expense');
        $this->get(route('accounting.expenses'))->assertViewHas('total', 200000.0)->assertSee('June rent');

        $expense = Expense::sole();
        $this->post(route('accounting.expenses.reverse', $expense), ['reason' => 'Paid twice'])->assertSessionHasNoErrors();
        $this->post(route('accounting.expenses.reverse', $expense), ['reason' => 'Again'])->assertStatus(409);

        $this->assertEquals(0, $this->balance('1100'));
        $this->get(route('accounting.expenses'))->assertViewHas('total', 0.0);
    }

    public function test_expenses_can_be_narrowed_to_one_branch(): void
    {
        $rent = Coa::where('code', '5300')->sole();
        $branches = collect(['North', 'South'])->map(fn (string $name) => Branch::create(['institution_id' => $rent->institution_id, 'name' => $name, 'code' => strtoupper($name), 'is_active' => true]));
        foreach ($branches as $at => $branch) {
            $this->post(route('accounting.expenses.store'), [
                'coa_id' => $rent->id, 'amount' => 1000 * ($at + 1), 'description' => "{$branch->name} rent", 'expense_date' => today()->toDateString(), 'payment_method' => 'Bank', 'branch_id' => $branch->id,
            ])->assertSessionHasNoErrors();
        }

        $this->get(route('accounting.expenses', ['branch' => $branches[1]->id]))->assertOk()
            ->assertViewHas('total', 2000.0)->assertViewHas('byAccount', fn ($byAccount) => (float) $byAccount->sum() === 2000.0)
            ->assertSee('South rent')->assertDontSee('North rent');
    }

    public function test_expense_cannot_be_booked_to_another_institution_or_an_asset(): void
    {
        $other = Coa::withoutGlobalScopes()->where('institution_id', $this->createInstitution('OTH')->id)->where('code', '5300')->sole();
        $cash = Coa::where('code', '1000')->sole();

        foreach ([$other, $cash] as $account) {
            $this->post(route('accounting.expenses.store'), ['coa_id' => $account->id, 'amount' => 1000, 'description' => 'X', 'expense_date' => '2026-06-20', 'payment_method' => 'Cash'])->assertSessionHasErrors('coa_id');
        }
    }

    public function test_insurer_gets_the_fee_less_commission_and_never_more_than_is_owed(): void
    {
        $this->post(route('insurance.insurers.store'), ['name' => 'Bima Co', 'commission_pct' => 25, 'is_active' => 1])->assertSessionHasNoErrors();
        $insurer = Insurer::sole();
        $this->payOutLoan($insurer);

        $this->assertJournal(['1500' => 300000, '1000' => -291000, '4200' => -3000, '4300' => -1500, '2800' => -4500], 'loan_disbursement');
        $pay = fn (int $amount) => $this->post(route('insurance.insurers.pay', $insurer), ['amount' => $amount, 'paid_on' => '2026-06-20', 'payment_method' => 'Bank']);
        $pay(4501)->assertSessionHasErrors('amount');
        $pay(4500)->assertSessionHasNoErrors();

        $this->assertEquals(0, $this->balance('2800'));
        $this->assertEquals(0, $insurer->premiumsOwed());
        $this->get(route('insurance.insurers'))->assertOk()->assertSee('Bima Co');
    }

    public function test_paid_claim_settles_the_loan_and_reopens_when_the_payment_is_reversed(): void
    {
        $loan = $this->payOutLoan(Insurer::create(['name' => 'Bima Co', 'commission_pct' => 0, 'institution_id' => $this->institution->id]));
        $this->post(route('insurance.claims.store'), ['loan_id' => $loan->id, 'event' => 'Death', 'event_date' => '2026-06-20'])->assertSessionHasNoErrors();
        $claim = InsuranceClaim::sole();
        $this->post(route('insurance.claims.store'), ['loan_id' => $loan->id, 'event' => 'Fire', 'event_date' => '2026-06-20'])->assertSessionHasErrors('loan_id');

        $this->post(route('insurance.claims.settle', $claim), ['amount_paid' => 300000, 'payment_method' => 'Bank'])->assertStatus(409);
        $claim->update(['sent_on' => '2026-06-20']);
        $this->post(route('insurance.claims.decide', $claim), ['status' => 'Approved'])->assertSessionHasNoErrors();
        $this->get(route('insurance.claims'))->assertOk()->assertSee('Pay the loan');
        $this->post(route('insurance.claims.settle', $claim), ['amount_paid' => (float) $claim->amount_claimed, 'payment_method' => 'Bank'])->assertSessionHasNoErrors();

        $this->assertSame('Paid', $loan->fresh()->status);
        $this->assertSame('Paid', $claim->fresh()->status);

        $this->post(route('loans.repayments.reverse', $loan->repayments()->sole()), ['reason' => 'Wrong loan'])->assertSessionHasNoErrors();
        $this->assertSame('Approved', $claim->fresh()->status);
        $this->assertContains($loan->fresh()->status, ['Disbursed', 'Active']);
    }

    public function test_claim_under_own_cover_is_an_expense_not_cash(): void
    {
        $loan = $this->payOutLoan();
        $cash = $this->balance('1000');
        $this->post(route('insurance.claims.store'), ['loan_id' => $loan->id, 'event' => 'Death', 'event_date' => '2026-06-20'])->assertSessionHasNoErrors();
        $claim = InsuranceClaim::sole();
        $this->post(route('insurance.claims.decide', $claim), ['status' => 'Approved']);
        $this->post(route('insurance.claims.settle', $claim))->assertSessionHasNoErrors();

        $this->assertSame('Paid', $loan->fresh()->status);
        $this->assertEquals($cash, $this->balance('1000'));
        $this->assertEquals((float) $claim->fresh()->amount_paid, $this->balance('6150'));
        $this->assertEquals(0, $this->balance('1500'));
    }

    public function test_loan_officer_sees_claims_but_cannot_answer_them(): void
    {
        $loan = $this->payOutLoan();
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
        $this->post(route('insurance.claims.store'), ['loan_id' => $loan->id, 'event' => 'Death', 'event_date' => '2026-06-20'])->assertSessionHasNoErrors();

        $this->get(route('insurance.claims'))->assertOk()->assertDontSee('>Answer<', false);
        $this->post(route('insurance.claims.decide', InsuranceClaim::sole()), ['status' => 'Approved'])->assertForbidden();
        $this->get(route('insurance.insurers'))->assertForbidden();
    }

    public function test_staff_member_is_added_without_a_username(): void
    {
        $role = Role::where('code', 'cashier')->sole();
        $this->post(route('users.store'), [
            'name' => 'Asha', 'email' => 'asha@test.example', 'phone' => '0700000000', 'password' => 'Ndizi-Mbivu-7', 'password_confirmation' => 'Ndizi-Mbivu-7', 'role_id' => $role->id, 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertSame('0700000000', User::where('email', 'asha@test.example')->sole()->phone);
        $this->assertNotEmpty(User::where('email', 'asha@test.example')->sole()->username);
    }

    public function test_client_who_finished_a_loan_and_has_nothing_left_counts_as_dropped_out(): void
    {
        $pay = fn (Loan $loan) => app(RepaymentService::class)->record($loan, app(RepaymentService::class)->payoffAmount($loan, now()), '2026-06-20', 'Cash');
        [$left, $saver, $running] = [$this->createDisbursedLoan($this->institution), null, null];
        $pay($left);
        $saver = $this->createLoan($this->institution, ['product_id' => $left->product_id, 'status' => 'Paid', 'disbursement_date' => '2026-05-01']);
        $saver->repayments()->create(['payment_no' => 'R-2', 'payment_date' => '2026-06-05', 'amount' => 1000, 'principal' => 1000, 'interest' => 0, 'payment_method' => 'Cash']);
        $this->savings(account: ['client_id' => $saver->client_id]);
        $this->createDisbursedLoan($this->institution, ['product_id' => $left->product_id]);

        $this->get(route('reports.client_survival'))->assertOk()
            ->assertViewHas('months', fn ($months) => $months->last()['finished'] === 2 && $months->last()['left'] === 1 && $months->last()['rate'] === 50.0);
    }

    public function test_statutory_page_opens_without_salaries(): void
    {
        $this->get(route('payroll.statutory', ['month' => '2026-05']))->assertOk()->assertSee('May 2026');
    }

    public function test_draft_journal_is_written_posted_and_voided(): void
    {
        [$rent, $cash] = [Coa::where('code', '5300')->sole(), Coa::where('code', '1000')->sole()];
        $this->post(route('accounting.journals.store'), ['entry_date' => '2026-06-20', 'description' => 'Rent', 'lines' => [
            ['coa_id' => $rent->id, 'debit' => 5000, 'credit' => ''], ['coa_id' => $cash->id, 'debit' => '', 'credit' => 5000],
        ]])->assertSessionHasNoErrors();
        $journal = JournalEntry::latest('id')->first();

        $this->get(route('accounting.journals.show', $journal))->assertSee('Post to the books');
        $this->post(route('accounting.journals.post', $journal))->assertSessionHasNoErrors();
        $this->get(route('accounting.journals', ['status' => 'Posted']))->assertSee('5,000.00');
        $this->get(route('accounting.journals.show', $journal))->assertSee('Void');
    }

    public function test_ledger_statements_and_cash_flow_agree(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        app(RepaymentService::class)->record($loan, 130000, '2026-05-25', 'Mobile_Money');
        app(RepaymentService::class)->record($loan->fresh(), 130000, '2026-06-20', 'Cash');
        $mobile = Coa::where('code', '1400')->sole();

        $this->get(route('accounting.ledger'))->assertViewHas('accounts', fn ($accounts) => $accounts->firstWhere('code', '1400')->closing == 130000);
        $this->get(route('accounting.ledger', ['coa_id' => $mobile->id, 'from' => '2026-06-01']))->assertViewHas('account', fn ($account) => $account->opening == 130000 && $account->closing == 130000);
        $this->get(route('accounting.cash_flow', ['from' => '2026-06-01', 'to' => '2026-06-30']))
            ->assertViewHas('opening', 130000.0)->assertViewHas('net', 130000.0)->assertViewHas('closing', 260000.0);
        $this->get(route('accounting.balance_sheet', ['to' => '2026-05-31']))->assertViewHas('totalAssets', fn ($total) => $total == 30000);
        $this->assertStringContainsString('130000.00', $this->get(route('accounting.ledger', ['export' => 'csv']))->streamedContent());
    }

    public function test_reconciliation_counts_the_opening_balance_and_agrees_only_without_a_difference(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        app(RepaymentService::class)->record($loan, 130000, '2026-05-25', 'Bank');
        app(RepaymentService::class)->record($loan->fresh(), 130000, '2026-06-20', 'Bank');
        $bank = Coa::where('code', '1100')->sole();
        $line = $bank->journalLines()->latest('id')->first();
        $this->travelTo('2026-07-02');
        $save = fn (float $closing) => $this->post(route('accounting.reconciliation.store'), [
            'coa_id' => $bank->id, 'started_at' => '2026-06-01', 'ended_at' => '2026-06-30', 'closing_balance' => $closing, 'cleared' => [$line->id], 'reconciled' => 1,
        ])->assertSessionHasNoErrors();

        $save(250000);
        $save(260000);

        $this->assertDatabaseHas('bank_reconciliations', ['closing_balance' => 260000, 'difference' => 0, 'reconciled' => true]);
        $this->assertDatabaseHas('bank_reconciliations', ['closing_balance' => 250000, 'difference' => -10000, 'reconciled' => false]);
        $this->get(route('accounting.reconciliation.index'))->assertSee('30 Jun 2026');
    }

    public function test_account_is_added_from_the_form_values_and_renamed(): void
    {
        $this->get(route('accounting.coa'))->assertSee('value="Expense"', false)->assertSee('value="Debit"', false);
        $this->post(route('accounting.coa.store'), ['code' => '6890', 'name' => 'Fuel', 'type' => 'Expense', 'normal_balance' => 'Debit'])->assertSessionHasNoErrors();
        $account = Coa::where('code', '6890')->sole();
        $this->put(route('accounting.coa.update', $account), ['name' => 'Fuel and oil', 'is_active' => 0])->assertSessionHasNoErrors();

        $this->assertSame('Fuel and oil', $account->fresh()->name);
    }

    public function test_principal_paid_back_can_be_lent_again(): void
    {
        app(RepaymentService::class)->record($this->createDisbursedLoan($this->institution), 130000, '2026-06-20', 'Cash');

        $this->get(route('accounting.loan_fund'))->assertViewHas('stats', fn ($stats) => $stats['available'] == -200000);
    }
}
