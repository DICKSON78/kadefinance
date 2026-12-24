<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Services\LoanBook;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** The portfolio must read the same on a past date whatever happened after it. */
class LoanBookTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01');
        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution); // paid out 1 June; due 1 July, 1 August, 1 September
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    /** @return list<array{float, int}> */
    private function on(string $date): array
    {
        return app(LoanBook::class)->at($date)->map(fn (array $row) => [$row['principal'], $row['days']])->all();
    }

    private function pay(float $amount, string $date): void
    {
        $this->travelTo($date);
        app(RepaymentService::class)->record($this->loan->fresh(), $amount, $date, 'Cash');
    }

    public function test_a_later_payment_does_not_change_how_the_loan_stood_before_it(): void
    {
        $this->pay(130000, '2026-08-15'); // settles both installments' interest first, then principal

        $this->assertSame([], $this->on('2026-05-31'));
        $this->assertSame([[300000.0, 0]], $this->on('2026-07-01'));
        $this->assertSame([[300000.0, 30]], $this->on('2026-07-31'));
        $this->assertSame([[300000.0, 44]], $this->on('2026-08-14'));
        $this->assertSame([[230000.0, 45]], $this->on('2026-08-15'));
    }

    public function test_a_loan_closed_or_written_off_later_was_still_in_the_portfolio(): void
    {
        $other = $this->createDisbursedLoan($this->institution, ['product_id' => $this->loan->product_id, 'disbursement_date' => '2026-06-01']);
        $this->travelTo('2026-08-15');
        $this->post(route('loans.writeoff', $other), ['reason' => 'Cannot be found'])->assertSessionHasNoErrors();
        $service = app(RepaymentService::class);
        $service->record($this->loan, $service->payoffAmount($this->loan, today()), today(), 'Cash');

        $this->assertSame([[300000.0, 44], [300000.0, 44]], $this->on('2026-08-14'));
        $this->assertSame([], $this->on('2026-08-15'));
    }

    public function test_classification_return_uses_principal_the_date_and_the_right_bands(): void
    {
        $this->pay(130000, '2026-08-15');

        $return = $this->get(route('compliance.classification', ['as_of' => '2026-08-14']))->assertOk()->viewData('return');
        $this->assertSame(['Substandard', 1, '300,000.00', '25.00%', '75,000.00', '225,000.00'], $return['rows'][2]);
        $this->assertSame(300000.0, $return['npl']);

        // Six to thirty days late is watched, not non-performing.
        $return = $this->get(route('compliance.classification', ['as_of' => '2026-07-20']))->viewData('return');
        $this->assertSame([1, 0.0], [$return['rows'][1][1], $return['npl']]);

        $this->get(route('compliance.classification', ['as_of' => '2027-01-01']))->assertSessionHasErrors('as_of');
    }

    public function test_a_restructured_loan_stays_substandard_until_four_installments_are_paid(): void
    {
        $this->post(route('loans.restructure.store', $this->loan), [
            'type' => 'tenure_extension', 'reason' => 'Lost harvest', 'new_tenor' => 6, 'new_interest_rate' => 10,
        ])->assertSessionHasNoErrors();

        $rows = $this->get(route('compliance.classification'))->viewData('return')['rows'];
        $this->assertSame([0, 1], [$rows[0][1], $rows[2][1]]);
    }

    public function test_trend_shows_the_portfolio_at_the_end_of_each_month(): void
    {
        $this->pay(130000, '2026-08-15');
        $this->travelTo('2026-09-10');

        $months = $this->get(route('reports.portfolio_trend'))->assertOk()->viewData('months');

        $this->assertEquals([0, 300000, 300000, 230000, 230000], $months->only(['2026-05', '2026-06', '2026-07', '2026-08', '2026-09'])->pluck('portfolio')->all());
        $this->assertEquals([0, 100, 100], [$months['2026-06']['par1'], $months['2026-07']['par1'], $months['2026-08']['par30']]);
    }
}
