<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\Coa;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\ProvisioningRule;
use App\Models\RecurringDeposit;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class BooksAndDepositsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
    }

    private function period(string $month, string $status = 'Open'): AccountingPeriod
    {
        return AccountingPeriod::create([
            'name' => $month, 'start_date' => "{$month}-01", 'end_date' => date('Y-m-t', strtotime("{$month}-01")),
            'status' => $status, 'institution_id' => $this->institution->id,
        ]);
    }

    private function balance(string $code): float
    {
        return (float) JournalEntryLine::where('coa_id', Coa::where('code', $code)->sole()->id)->sum(DB::raw('debit - credit'));
    }

    public function test_nothing_is_recorded_in_a_closed_period(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->period('2026-06', 'Closed');

        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('loans.repay', $loan), ['amount' => 10000, 'payment_method' => 'Cash', 'payment_date' => '2026-06-30'])->assertSessionHasErrors();

        $this->assertDatabaseCount('loan_repayments', 0);
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertSame(0.0, (float) $loan->schedules()->sum('paid_total'));

        $accounts = Coa::whereIn('code', ['1000', '1100'])->pluck('id');
        $this->post(route('accounting.journals.store'), [
            'entry_date' => '2026-06-30', 'description' => 'Banked',
            'lines' => [['coa_id' => $accounts[1], 'debit' => 100, 'credit' => 0], ['coa_id' => $accounts[0], 'debit' => 0, 'credit' => 100]],
        ])->assertSessionHasErrors();
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_periods_close_in_order_and_reopen_in_reverse(): void
    {
        [$may, $june] = [$this->period('2026-05'), $this->period('2026-06')];
        $this->actingAs($this->createStaff($this->institution, 'Accountant'));

        $this->post(route('accounting.periods.close', $june))->assertSessionHasErrors('general');
        $this->post(route('accounting.periods.close', $may))->assertSessionHasNoErrors();
        $this->post(route('accounting.periods.close', $june))->assertSessionHasNoErrors();
        $this->post(route('accounting.periods.open', $may), ['reason' => 'A bill was missing'])->assertSessionHasErrors('general');

        $this->assertSame(['Closed', 'Closed'], [$may->fresh()->status, $june->fresh()->status]);
    }

    public function test_journal_of_a_loan_movement_cannot_be_voided_by_itself(): void
    {
        app(RepaymentService::class)->record($this->createDisbursedLoan($this->institution), 10000, today(), 'Cash');
        $journal = JournalEntry::sole();

        $this->actingAs($this->createStaff($this->institution, 'Accountant'))
            ->post(route('accounting.journals.void', $journal), ['reason' => 'Mistake'])->assertSessionHasErrors('general');

        $this->assertSame('Posted', $journal->fresh()->status);
    }

    public function test_provisions_book_only_the_change_and_are_released_when_loans_are_repaid(): void
    {
        foreach ([[0, 5, 1], [6, 30, 5], [31, 60, 25]] as [$from, $to, $percent]) {
            ProvisioningRule::create(['name' => "{$from}-{$to}", 'min_par_days' => $from, 'max_par_days' => $to, 'provision_percentage' => $percent, 'is_active' => true, 'institution_id' => $this->institution->id]);
        }
        $loan = $this->createDisbursedLoan($this->institution); // first installment due today
        $this->actingAs($this->createStaff($this->institution, 'Accountant'));
        $post = fn () => $this->post(route('accounting.provisions.post'))->assertSessionHasNoErrors();

        $post();
        $this->assertSame([3000.0, -3000.0], [$this->balance('5500'), $this->balance('1510')]);

        // Ten days late: 5% of the whole 300,000, not of the late installment.
        $this->travelTo('2026-07-11');
        $post();
        $post();
        $this->assertSame([15000.0, -15000.0], [$this->balance('5500'), $this->balance('1510')]);

        $service = app(RepaymentService::class);
        $service->record($loan, $service->payoffAmount($loan, today()), today(), 'Cash');
        $post();
        $this->assertSame([0.0, 0.0], [$this->balance('5500'), $this->balance('1510')]);
    }

    public function test_provisions_cannot_be_posted_for_a_future_date(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Accountant'))
            ->post(route('accounting.provisions.post'), ['as_of_date' => '2026-07-02'])->assertSessionHasErrors('as_of_date');
    }

    public function test_statistical_return_counts_only_loans_paid_out_in_the_quarter(): void
    {
        $june = $this->createDisbursedLoan($this->institution); // 1 June, second quarter
        $this->createDisbursedLoan($this->institution, ['product_id' => $june->product_id, 'disbursement_date' => '2026-07-01', 'disbursed_amount' => 500000]);
        $this->createLoan($this->institution, ['product_id' => $june->product_id]);

        $metrics = $this->actingAs($this->createStaff($this->institution, 'Accountant'))
            ->get(route('compliance.statistical', ['year' => 2026, 'quarter' => 'Q2']))->assertOk()->viewData('data')['metrics'];

        // The loan paid out on 1 July was not yet in the portfolio at the end of June.
        $this->assertEquals([1, 300000, 300000, 120], [
            $metrics['Loans Disbursed in Period'], $metrics['Amount Disbursed in Period (TZS)'],
            $metrics['Gross Loan Portfolio (TZS)'], $metrics['Avg Lending Rate (% per year)'],
        ]);
    }

    private function openFixedDeposit(array $data = []): FixedDeposit
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('savings.fixed_deposits.store'), [
            'client_id' => $this->createClient($this->institution)->id, 'principal_amount' => 1000000, 'tenor_days' => 73, 'interest_rate' => 10, ...$data,
        ])->assertSessionHasNoErrors();

        return FixedDeposit::latest('id')->first();
    }

    public function test_fixed_deposit_pays_its_interest_when_closed(): void
    {
        $deposit = $this->openFixedDeposit(); // 73 days is a fifth of a year: 20,000
        $this->travelTo('2026-10-30');

        $this->get(route('savings.fixed_deposits.show', $deposit))->assertOk();
        $this->post(route('savings.fixed_deposits.close', $deposit))->assertSessionHasNoErrors();

        $this->assertJournal(['2100' => 1000000, '5000' => 20000, '1000' => -1020000], 'fixed_deposit_close');
        $this->post(route('savings.fixed_deposits.close', $deposit))->assertForbidden();
    }

    public function test_early_closing_can_forfeit_part_of_the_interest_but_never_the_principal(): void
    {
        $deposit = $this->openFixedDeposit(['tenor_days' => 365]);
        $this->travelTo('2026-09-12'); // 73 days

        $this->post(route('savings.fixed_deposits.close', $deposit), ['early_close_penalty' => 20001])->assertSessionHasErrors('early_close_penalty');
        $this->post(route('savings.fixed_deposits.close', $deposit), ['early_close_penalty' => 15000])->assertSessionHasNoErrors();

        $this->assertJournal(['2100' => 1000000, '5000' => 5000, '1000' => -1005000], 'fixed_deposit_close');
    }

    public function test_matured_deposits_renew_with_their_interest_or_wait_for_the_client(): void
    {
        $renewing = $this->openFixedDeposit(['auto_renewal' => 1]);
        $waiting = $this->openFixedDeposit();
        $this->travelTo('2026-09-13');

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame(['Renewed', 'Matured'], [$renewing->fresh()->status, $waiting->fresh()->status]);
        $renewal = FixedDeposit::where('renewed_from_id', $renewing->id)->sole();
        $this->assertSame([1020000.0, '2026-09-12', 'Active'], [(float) $renewal->principal_amount, $renewal->start_date->toDateString(), $renewal->status]);
        $this->assertJournal(['5000' => 20000, '2100' => -20000], 'fixed_deposit_renewal');
    }

    public function test_recurring_deposit_collects_installments_and_returns_them_with_interest(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('savings.recurring_deposits.store'), [
            'client_id' => $this->createClient($this->institution)->id, 'installment_amount' => 100000, 'total_installments' => 3, 'interest_rate' => 36.5,
        ])->assertSessionHasNoErrors();
        $deposit = RecurringDeposit::sole();

        $this->post(route('savings.recurring_deposits.pay', $deposit), ['installments' => 4])->assertSessionHasErrors('installments');
        $this->post(route('savings.recurring_deposits.pay', $deposit))->assertSessionHasNoErrors();
        $this->travelTo('2026-07-31');
        $this->post(route('savings.recurring_deposits.pay', $deposit))->assertSessionHasNoErrors();
        $this->get(route('savings.recurring_deposits.show', $deposit))->assertOk();
        $this->assertSame([200000.0, 2], [(float) $deposit->fresh()->balance, $deposit->fresh()->paid_installments]);

        // 0.1% a day: 40 days on the first 100,000 and 10 days on the second.
        $this->travelTo('2026-08-10');
        $this->post(route('savings.recurring_deposits.close', $deposit))->assertSessionHasNoErrors();

        $this->assertJournal(['2200' => 200000, '5000' => 5000, '1000' => -205000], 'recurring_deposit_close');
        $this->assertSame(0.0, $this->balance('2200'));
    }
}
