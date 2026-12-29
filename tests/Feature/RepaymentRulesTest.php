<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** GN 679 of 2019, reg. 42, and the correction of mistakes. */
class RepaymentRulesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private RepaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->service = app(RepaymentService::class);
    }

    /** Paid out on 1 June: 130,000 due on 1 July, 1 August and 1 September. */
    private function loan(array $product = []): Loan
    {
        return $this->createDisbursedLoan($this->institution, [
            'product_id' => $this->createLoanProduct($this->institution, $product)->id,
        ]);
    }

    private function split(LoanRepayment $repayment): array
    {
        return array_map('floatval', $repayment->only(['interest', 'fees', 'penalty', 'principal']));
    }

    public function test_payment_settles_interest_of_all_late_installments_before_penalty_and_principal(): void
    {
        $loan = $this->loan(['penalty_rate' => 30]);
        $this->travelTo('2026-08-01');

        // 31 days late on 100,000 at 30% per 30 days: 31,000.
        $first = $this->service->record($loan, 60000, today(), 'Cash');
        $second = $this->service->record($loan, 41000, today(), 'Cash');

        $this->assertSame(['interest' => 60000.0, 'fees' => 0.0, 'penalty' => 0.0, 'principal' => 0.0], $this->split($first));
        $this->assertSame(['interest' => 0.0, 'fees' => 0.0, 'penalty' => 31000.0, 'principal' => 10000.0], $this->split($second));
    }

    public function test_penalty_accrues_on_what_is_still_late_and_is_not_charged_twice(): void
    {
        $loan = $this->loan(['penalty_rate' => 30]);
        $this->travelTo('2026-07-31');
        $this->service->record($loan, 110000, today(), 'Cash'); // 30,000 interest, 30,000 penalty, 50,000 principal

        // Fifteen more days on the 50,000 left: 7,500.
        $this->travelTo('2026-08-15');
        $this->service->record($loan, 30000, today(), 'Cash');
        $this->assertSame(37500.0, (float) $loan->schedules()->where('installment_no', 1)->value('penalty'));
    }

    public function test_flat_penalty_is_charged_once_per_late_installment(): void
    {
        $loan = $this->loan(['penalty_rate' => 15000, 'penalty_type' => 'flat']);

        $this->travelTo('2026-07-10');
        $first = $this->service->record($loan, 50000, today(), 'Cash');
        $this->travelTo('2026-07-25');
        $second = $this->service->record($loan, 20000, today(), 'Cash');

        $this->assertSame([15000.0, 0.0], [(float) $first->penalty, (float) $second->penalty]);
    }

    public function test_clearing_the_loan_early_charges_interest_only_to_that_day(): void
    {
        $loan = $this->loan();
        $this->travelTo('2026-07-16'); // 15 of 31 days into the second month

        // 300,000 + 30,000 for June + 30,000 x 15/31.
        $this->assertSame(344516.0, $this->service->payoffAmount($loan, today()));

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.repay', $loan), ['amount' => 344516, 'payment_method' => 'Cash', 'payment_date' => today()->toDateString()])
            ->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertSame(['Paid', 0.0], [$loan->status, (float) $loan->outstandingBalance]);
        $this->assertJournal(['1000' => 344516, '1500' => -300000, '4000' => -44516], 'loan_repayment');
    }

    public function test_interest_paid_in_advance_is_credited_when_the_loan_is_cleared(): void
    {
        $loan = $this->loan();
        $this->service->record($loan, 260000, today(), 'Cash'); // July's installment and all of August's

        // 100,000 left, less the 30,000 paid for a month that will not be used.
        $this->assertSame(70000.0, $this->service->payoffAmount($loan, today()));
        $this->service->record($loan, 70000, today(), 'Cash');

        $this->assertSame('Paid', $loan->fresh()->status);
        $this->assertSame([300000.0, 30000.0], [(float) LoanRepayment::sum('principal'), (float) LoanRepayment::sum('interest')]);
    }

    public function test_payment_above_the_payoff_is_refused(): void
    {
        $loan = $this->loan();

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.repay', $loan), ['amount' => 330001, 'payment_method' => 'Cash', 'payment_date' => today()->toDateString()])
            ->assertSessionHasErrors('general');

        $this->assertDatabaseCount('loan_repayments', 0);
    }

    public function test_extra_money_pays_coming_installments_in_advance_by_default(): void
    {
        $loan = $this->loan();
        $this->service->record($loan, 260000, today(), 'Cash');

        $this->assertSame(['Paid', 'Paid', 'Pending'], $loan->schedules()->orderBy('installment_no')->pluck('status')->all());
    }

    public function test_extra_money_can_reduce_the_principal_and_its_interest(): void
    {
        $loan = $this->loan();

        // 130,000 is due; the other 100,000 halves the 200,000 still to come.
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.repay', $loan), [
                'amount' => 230000, 'payment_method' => 'Cash', 'payment_date' => today()->toDateString(), 'excess_to' => 'reduce_principal',
            ])->assertSessionHasNoErrors();

        $rows = $loan->schedules()->orderBy('installment_no')->get();
        $this->assertSame([0.0, 65000.0, 65000.0], $rows->map(fn ($row) => $row->unpaid())->all());
        $this->assertSame(100000.0, (float) $loan->fresh()->outstandingPrincipal);
        $this->assertSame(300000.0, (float) $rows->sum('principal'));
    }

    public function test_reversal_restores_the_loan_and_the_ledger(): void
    {
        $loan = $this->loan(['penalty_rate' => 30]);
        $this->travelTo('2026-07-11');
        $original = $loan->schedules()->orderBy('id')->get()->map->getAttributes()->map(fn ($row) => collect($row)->except('updated_at')->all())->all();
        $repayment = $this->service->record($loan, $this->service->payoffAmount($loan, today()), today(), 'Cash');
        $this->assertSame('Paid', $loan->fresh()->status);

        $this->actingAs($this->createStaff($this->institution, 'Accountant'))
            ->post(route('loans.repayments.reverse', $repayment), ['reason' => 'Wrong loan'])->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertEquals($original, $loan->schedules()->orderBy('id')->get()->map->getAttributes()->map(fn ($row) => collect($row)->except('updated_at')->all())->all());
        $this->assertSame(['Disbursed', null], [$loan->status, $loan->closed_date]);
        $this->assertSame(0.0, (float) $loan->totalPaid);
        $this->assertSame(0, LoanRepayment::count());
        $balances = JournalEntryLine::selectRaw('coa_id, SUM(debit) - SUM(credit) as net')->groupBy('coa_id')->pluck('net');
        $this->assertCount(4, $balances);
        $this->assertSame(0.0, (float) $balances->map(fn ($net) => abs($net))->sum());
    }

    public function test_reversing_an_older_payment_counts_the_later_ones_again(): void
    {
        $loan = $this->loan();
        $first = $this->service->record($loan, 30000, today(), 'Cash');
        $second = $this->service->record($loan, 50000, today(), 'Bank');
        $this->assertSame(50000.0, (float) $second->principal);

        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('loans.repayments.reverse', $first), ['reason' => 'Mistake'])->assertSessionHasNoErrors();

        // The second payment is now the first one, so it settles the interest.
        $this->assertSame(['interest' => 30000.0, 'fees' => 0.0, 'penalty' => 0.0, 'principal' => 20000.0], $this->split($second->fresh()));
        $this->assertSame(50000.0, (float) $loan->fresh()->totalPaid);
        $this->assertJournal(['1500' => 30000, '4000' => -30000], 'loan_repayment_adjustment', $second->id);
        $this->assertSame([-30000.0, -20000.0, 0.0, 50000.0], array_map(fn (string $code) => $this->balance($code), ['4000', '1500', '1000', '1100']));

        // Undoing the second as well leaves nothing behind, though its journal was corrected in between.
        $this->service->reverse($second->fresh(), 'Mistake too', $loan->created_by ?? $this->createStaff($this->institution, 'Director')->id);
        $this->assertSame([0.0, 0.0, 0.0, 0.0], array_map(fn (string $code) => $this->balance($code), ['4000', '1500', '1000', '1100']));
    }

    public function test_money_of_an_earlier_day_is_counted_on_its_own_day(): void
    {
        $terms = ['penalty_rate' => 30];
        $inOrder = $this->loan($terms);
        $late = $this->createDisbursedLoan($this->institution, ['product_id' => $inOrder->product_id]);
        $this->travelTo('2026-08-01');

        foreach ([[$inOrder, ['2026-07-01', '2026-07-31']], [$late, ['2026-07-31', '2026-07-01']]] as [$loan, $days]) {
            foreach ($days as $day) {
                $this->service->record($loan, $day === '2026-07-01' ? 130000 : 20000, $day, 'Cash');
            }
        }

        $state = fn (Loan $loan) => $loan->schedules()->orderBy('installment_no')->get()->map(fn ($row) => array_map('floatval', $row->only(['paid_principal', 'paid_interest', 'penalty', 'balance'])))->all();
        $this->assertSame($state($inOrder), $state($late));
        $this->assertSame(0.0, (float) $late->schedules()->sum('penalty'));
    }

    public function test_a_payment_before_a_restructure_cannot_be_reversed(): void
    {
        $loan = $this->loan();
        $first = $this->service->record($loan, 30000, today(), 'Cash');
        $loan->update(['restructure_count' => 1]);

        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('loans.repayments.reverse', $first), ['reason' => 'Mistake'])->assertSessionHasErrors('general');
        $this->assertNull($first->fresh()->reversed_at);
    }

    /** Debit less credit on an account. */
    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::query()->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')->where('coas.institution_id', $this->institution->id)->where('coas.code', $code)
            ->selectRaw('COALESCE(SUM(debit - credit), 0) as net')->value('net'), 2);
    }

    public function test_cashier_cannot_reverse_a_payment(): void
    {
        $repayment = $this->service->record($this->loan(), 10000, today(), 'Cash');

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.repayments.reverse', $repayment), ['reason' => 'Mistake'])->assertForbidden();
    }
}
