<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ReportPagesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution);
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function pay(float $amount, string $date): LoanRepayment
    {
        app(RepaymentService::class)->record($this->loan->fresh(), $amount, $date, 'Cash');

        return $this->loan->repayments()->latest('id')->first();
    }

    public function test_collections_split_each_payment_and_name_its_loan(): void
    {
        $this->pay(130000, '2026-06-20');

        $this->get(route('reports.collections'))->assertOk()
            ->assertSeeInOrder(['Payments', $this->loan->loan_no, $this->loan->client->full_name, '130,000', '100,000', '30,000']);
    }

    public function test_par_counts_only_loans_that_are_late(): void
    {
        $this->get(route('reports.par'))->assertViewHas('atRiskCount', 0)->assertViewHas('parRatio', fn ($ratio) => $ratio == 0);

        $this->loan->schedules()->orderBy('installment_no')->first()->update(['due_date' => '2026-06-10']);

        $this->get(route('reports.par'))->assertViewHas('atRiskCount', 1)->assertViewHas('parRatio', fn ($ratio) => $ratio == 100);
        $this->get(route('reports.loan_product_performance'))
            ->assertViewHas('rows', fn (array $rows) => $rows[0]['par_amount'] == 300000 && $rows[0]['par_pct'] == 100);
    }

    public function test_trend_puts_collections_in_the_month_they_were_paid(): void
    {
        $this->pay(130000, '2026-06-20');

        $this->get(route('reports.portfolio_trend'))
            ->assertViewHas('months', fn ($months) => $months['2026-06']['collections'] == 130000 && $months['2026-05']['collections'] == 0);
    }

    public function test_trial_balance_adds_up_only_the_chosen_dates(): void
    {
        $this->pay(130000, '2026-06-01');
        $this->pay(130000, '2026-06-20');

        $cash = fn (array $dates) => $this->get(route('accounting.trial_balance', $dates))->assertOk()->viewData('accounts')->firstWhere('code', '1000');

        $this->assertEquals(260000, $cash([])->debits);
        $this->assertEquals(130000, $cash(['from' => '2026-06-10'])->debits);
        $this->get(route('accounting.trial_balance', ['from' => '2026-06-10']))->assertSee('130,000.00')
            ->assertViewHas('accounts', fn ($accounts) => $accounts->firstWhere('code', '1000')->opening == 130000 && $accounts->firstWhere('code', '1000')->closing == 260000);
    }

    public function test_income_statement_takes_back_the_income_of_a_reversed_payment(): void
    {
        $this->pay(130000, '2026-06-01');
        $second = $this->pay(130000, '2026-06-20');
        $this->get(route('accounting.income_statement', ['from' => '2026-06-10']))->assertViewHas('totalIncome', fn ($income) => $income == 30000);

        $this->post(route('loans.repayments.reverse', $second), ['reason' => 'Wrong loan'])->assertSessionHasNoErrors();

        $this->get(route('accounting.income_statement'))->assertViewHas('totalIncome', fn ($income) => $income == 30000);
    }
}
