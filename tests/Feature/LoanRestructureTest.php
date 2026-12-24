<?php

namespace Tests\Feature;

use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanRestructureTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($institution, [
            'product_id' => $this->createLoanProduct($institution, ['penalty_rate' => 30])->id,
        ]);
        $this->actingAs($this->createStaff($institution, 'Director'));
    }

    private function restructure(array $overrides = []): TestResponse
    {
        return $this->post(route('loans.restructure.store', $this->loan), [
            'type' => 'tenure_extension',
            'reason' => 'Crop failure',
            'new_tenor' => 4,
            'new_interest_rate' => 5,
            ...$overrides,
        ]);
    }

    public function test_restructure_keeps_payments_and_reschedules_the_remaining_principal(): void
    {
        // First installment in full, then 30,000 interest and 20,000 principal of the second.
        app(RepaymentService::class)->record($this->loan, 180000, today(), 'Cash');

        $this->restructure()->assertSessionHasNoErrors();

        $loan = $this->loan->fresh();
        $schedules = $loan->schedules()->orderBy('installment_no')->get();
        $this->assertSame([1, 2, 3, 4, 5, 6], $schedules->pluck('installment_no')->map(fn ($n) => (int) $n)->all());
        $this->assertSame(['Paid', 'Paid', 'Pending', 'Pending', 'Pending', 'Pending'], $schedules->pluck('status')->all());

        $new = $schedules->slice(2)->values();
        $this->assertSame(180000.0, (float) $new->sum('principal'));
        $this->assertSame([9000.0, 9000.0, 9000.0, 9000.0], $new->map(fn ($s) => (float) $s->interest)->all());
        $this->assertSame(
            array_map(fn (int $month) => today()->addMonthsNoOverflow($month)->toDateString(), [1, 2, 3, 4]),
            $new->map(fn ($s) => $s->due_date->toDateString())->all()
        );
        $this->assertSame(180000.0, (float) $loan->outstandingPrincipal);
        $this->assertSame(216000.0, (float) $loan->outstandingBalance);
        $this->assertSame(180000.0, (float) LoanRepayment::sum('amount'));
    }

    public function test_forgiven_amount_reduces_the_new_principal_and_the_portfolio(): void
    {
        $this->restructure(['arrears_forgiven' => 50000])->assertSessionHasNoErrors();

        $this->assertSame(250000.0, (float) $this->loan->fresh()->outstandingPrincipal);
        $this->assertJournal(['1510' => 50000, '1500' => -50000], 'loan_restructure');
    }

    public function test_forgiving_the_whole_principal_is_rejected(): void
    {
        $this->restructure(['arrears_forgiven' => 300000])->assertSessionHasErrors('arrears_forgiven');

        $this->assertSame(3, $this->loan->schedules()->count());
    }

    public function test_repayment_holiday_defers_everything_to_the_installments_after_it(): void
    {
        $this->restructure(['type' => 'repayment_holiday', 'new_tenor' => 5, 'new_interest_rate' => 10, 'holiday_installments' => 2])->assertSessionHasNoErrors();

        $schedules = $this->loan->fresh()->schedules()->orderBy('installment_no')->get();
        $this->assertCount(3, $schedules);
        $this->assertSame(today()->addMonthsNoOverflow(3)->toDateString(), $schedules[0]->due_date->toDateString());
        $this->assertSame([90000.0, 30000.0, 30000.0], $schedules->map(fn ($s) => (float) $s->interest)->all());
        $this->assertSame(300000.0, (float) $schedules->sum('principal'));
    }
}
