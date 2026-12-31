<?php

namespace Tests\Feature;

use App\Models\Coa;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Services\RepaymentService;
use App\Support\ChartOfAccounts;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class JournalPostingTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = $this->createInstitution();
    }

    private function createSavingsAccount(float $balance = 0): SavingsAccount
    {
        $product = SavingsProduct::create([
            'name' => 'Ordinary', 'code' => 'SAV', 'type' => 'Voluntary', 'interest_rate' => 5,
            'min_balance' => 0, 'min_deposit' => 0, 'min_withdrawal' => 0,
            'is_active' => true, 'institution_id' => $this->institution->id,
        ]);

        return SavingsAccount::create([
            'account_no' => 'SA-1', 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id,
            'balance' => $balance, 'status' => 'Active', 'opened_at' => now(), 'institution_id' => $this->institution->id,
        ]);
    }

    public function test_disbursement_books_principal_net_cash_and_fees(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Approved', 'processing_fee' => 6000, 'insurance_fee' => 3000]);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), ...$this->toBank()])
            ->assertSessionHasNoErrors();

        $this->assertSame('Disbursed', $loan->fresh()->status);
        $this->assertJournal(['1500' => 300000, '1100' => -291000, '4200' => -6000, '4300' => -3000], 'loan_disbursement', $loan->id);
    }

    public function test_repayment_books_principal_and_interest(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.repay', $loan), ['amount' => 80000, 'payment_method' => 'Mobile_Money', 'reference' => 'QX1', 'payment_date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $this->assertJournal(['1400' => 80000, '4000' => -30000, '1500' => -50000], 'loan_repayment');
    }

    public function test_gateway_overpayment_is_held_as_a_payable(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);

        app(RepaymentService::class)->record($loan, 400000, today(), 'Clickpesa', allowExcess: true);

        // One month has passed, so only one month of interest is owed.
        $this->assertJournal(['1400' => 400000, '4000' => -30000, '1500' => -300000, '2300' => -70000], 'loan_repayment');
    }

    public function test_savings_deposit_and_withdrawal_move_the_client_liability(): void
    {
        $account = $this->createSavingsAccount();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'));

        $this->post(route('savings.deposit', $account), ['amount' => 50000])->assertSessionHasNoErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 20000])->assertSessionHasNoErrors();

        $this->assertSame(30000.0, (float) $account->fresh()->balance);
        $this->assertJournal(['1000' => 50000, '2000' => -50000], 'savings_deposit');
        $this->assertJournal(['2000' => 20000, '1000' => -20000], 'savings_withdrawal');
    }

    public function test_daily_withdrawal_limit_is_enforced_when_set(): void
    {
        $account = $this->createSavingsAccount(100000);
        $account->product->update(['max_withdrawal_per_day' => 30000]);
        $this->actingAs($this->createStaff($this->institution, 'Cashier'));

        $this->post(route('savings.withdraw', $account), ['amount' => 20000])->assertSessionHasNoErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 20000])->assertSessionHasErrors('amount');

        $this->assertSame(80000.0, (float) $account->fresh()->balance);
    }

    public function test_withdrawal_above_the_balance_changes_nothing(): void
    {
        $account = $this->createSavingsAccount(10000);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('savings.withdraw', $account), ['amount' => 20000]);

        $this->assertSame(10000.0, (float) $account->fresh()->balance);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_fixed_deposit_is_booked_when_opened_and_closed(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'));

        $this->post(route('savings.fixed_deposits.store'), [
            'client_id' => $this->createClient($this->institution)->id, 'principal_amount' => 100000, 'tenor_days' => 90, 'interest_rate' => 8,
        ])->assertSessionHasNoErrors();
        $deposit = FixedDeposit::sole();
        $this->post(route('savings.fixed_deposits.close', $deposit))->assertSessionHasNoErrors();

        $this->assertSame('Closed', $deposit->fresh()->status);
        $this->assertJournal(['1000' => 100000, '2100' => -100000], 'fixed_deposit_open');
        $this->assertJournal(['2100' => 100000, '1000' => -100000], 'fixed_deposit_close');
    }

    public function test_failed_journal_rolls_the_repayment_back(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        JournalEntry::creating(fn () => throw new \RuntimeException('Ledger unavailable'));

        try {
            app(RepaymentService::class)->record($loan, 80000, today(), 'Cash');
            $this->fail('The repayment should not have been recorded.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Ledger unavailable', $e->getMessage());
        }

        $this->assertDatabaseCount('loan_repayments', 0);
        $this->assertSame(390000.0, (float) $loan->fresh()->outstandingBalance);
    }

    public function test_two_institutions_record_repayments_with_distinct_numbers_and_their_own_accounts(): void
    {
        $other = $this->createInstitution('OTH');
        $loans = [$this->createDisbursedLoan($this->institution), $this->createDisbursedLoan($other)];
        foreach ($loans as $loan) {
            Tenant::clear(); // a new request starts without a tenant
            $this->actingAs($this->createStaff($loan->institution, 'Cashier'))
                ->post(route('loans.repay', $loan), ['amount' => 30000, 'payment_method' => 'Cash', 'payment_date' => today()->toDateString()])
                ->assertSessionHasNoErrors()->assertSessionHas('success');
        }

        $this->assertCount(2, LoanRepayment::withoutGlobalScopes()->pluck('payment_no')->unique());
        $entries = JournalEntry::withoutGlobalScopes()->get();
        $this->assertCount(2, $entries->pluck('journal_no')->unique());
        foreach ($entries as $entry) {
            $owners = $entry->lines()->withoutGlobalScopes()->get()
                ->map(fn (JournalEntryLine $line) => Coa::withoutGlobalScopes()->find($line->coa_id)->institution_id)
                ->unique()->all();
            $this->assertEquals([$entry->institution_id], $owners);
        }
    }

    public function test_chart_of_accounts_is_added_once_per_institution(): void
    {
        $this->assertSame(0, ChartOfAccounts::ensureFor($this->institution->id));
    }

    private function createHistory(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        LoanRepayment::create(['loan_id' => $loan->id, 'payment_no' => 'OLD-1', 'payment_date' => today()->toDateString(), 'amount' => 80000, 'principal' => 50000, 'interest' => 30000, 'payment_method' => 'Cash']);
        LoanRepayment::create(['loan_id' => $loan->id, 'payment_no' => 'OLD-2', 'payment_date' => today()->toDateString(), 'amount' => 10000, 'principal' => 4000, 'interest' => 0, 'payment_method' => 'Cash']);
    }

    public function test_backfill_without_commit_writes_nothing(): void
    {
        $this->createHistory();

        $this->artisan('accounting:backfill-journals')->expectsOutputToContain('Dry run')->assertSuccessful();

        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_backfill_posts_each_past_movement_once_and_skips_unbalanced_ones(): void
    {
        $this->createHistory();

        $this->artisan('accounting:backfill-journals', ['--commit' => true])->expectsOutputToContain('Not posted')->assertSuccessful();
        $lines = JournalEntryLine::withoutGlobalScopes()->count();
        $this->artisan('accounting:backfill-journals', ['--commit' => true])->assertSuccessful();

        $this->assertJournal(['1500' => 300000, '1000' => -300000], 'loan_disbursement');
        $this->assertJournal(['1000' => 80000, '1500' => -50000, '4000' => -30000], 'loan_repayment');
        $this->assertDatabaseCount('journal_entries', 2);
        $this->assertSame($lines, JournalEntryLine::withoutGlobalScopes()->count());
    }
}
