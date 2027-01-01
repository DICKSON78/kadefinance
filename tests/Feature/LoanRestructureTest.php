<?php

namespace Tests\Feature;

use App\Models\AuditLog;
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
        // 9,000 a month, less the 30,000 of interest that was paid for a month that had not come yet.
        $this->assertSame([0.0, 0.0, 0.0, 6000.0], $new->map(fn ($s) => (float) $s->interest)->all());
        $this->assertSame(
            array_map(fn (int $month) => today()->addMonthsNoOverflow($month)->toDateString(), [1, 2, 3, 4]),
            $new->map(fn ($s) => $s->due_date->toDateString())->all()
        );
        $this->assertSame(180000.0, (float) $loan->outstandingPrincipal);
        $this->assertSame(186000.0, (float) $loan->outstandingBalance);
        $this->assertSame(180000.0, (float) LoanRepayment::sum('amount'));
    }

    public function test_forgiven_amount_reduces_the_new_principal_and_the_portfolio(): void
    {
        $this->restructure(['arrears_forgiven' => 50000])->assertSessionHasNoErrors();

        $this->assertSame(250000.0, (float) $this->loan->fresh()->outstandingPrincipal);
        // No allowance was held, so the whole loss is a cost at once.
        $this->assertJournal(['5500' => 50000, '1500' => -50000], 'loan_restructure');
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
        // The 30,000 due today was not paid: 10,000 of it goes with each.
        $this->assertSame([100000.0, 40000.0, 40000.0], $schedules->map(fn ($s) => (float) $s->interest)->all());
        $this->assertSame(300000.0, (float) $schedules->sum('principal'));
    }

    public function test_unpaid_interest_and_late_charges_go_into_the_new_installments(): void
    {
        // Two installments late: 60,000 interest earned, late charges on 200,000 of principal, and part of the third month.
        $this->travel(70)->days();
        $owed = app(RepaymentService::class)->owedBesidesPrincipal($this->loan->fresh(), today());
        $payoff = app(RepaymentService::class)->payoffAmount($this->loan->fresh(), today());
        $this->assertGreaterThan(60000, $owed['interest']);
        $this->assertGreaterThan(0, $owed['penalty']);

        $this->restructure(['new_interest_rate' => 0])->assertSessionHasNoErrors();

        $loan = $this->loan->fresh();
        $rows = $loan->schedules()->get();
        $this->assertSame(300000.0, (float) $rows->sum('principal'));
        $this->assertSame($owed['interest'], (float) $rows->sum('interest'));
        $this->assertSame($owed['penalty'], (float) $rows->sum('penalty'));
        $this->assertSame($payoff, app(RepaymentService::class)->payoffAmount($loan, today()), 'Nobody owes more or less the moment the terms change.');
        $change = $loan->restructures()->sole();
        $this->assertSame([$owed['interest'], $owed['penalty']], [(float) $change->interest_carried, (float) $change->charges_carried]);
    }

    public function test_forgiven_interest_and_charges_are_written_down(): void
    {
        $this->travel(70)->days();
        $owed = app(RepaymentService::class)->owedBesidesPrincipal($this->loan->fresh(), today());

        $this->restructure(['new_interest_rate' => 0, 'interest_forgiven' => $owed['interest'] + 1])->assertSessionHasErrors('general');
        $this->restructure(['new_interest_rate' => 0, 'interest_forgiven' => $owed['interest'], 'charges_forgiven' => 1000])->assertSessionHasNoErrors();

        $rows = $this->loan->fresh()->schedules()->get();
        $this->assertSame([0.0, $owed['penalty'] - 1000], [(float) $rows->sum('interest'), (float) $rows->sum('penalty')]);
        $this->assertSame([$owed['interest'], 1000.0], [(float) $this->loan->restructures()->sole()->interest_forgiven, (float) $this->loan->restructures()->sole()->charges_forgiven]);
        $this->assertStringContainsString('Forgiven: principal 0, interest '.number_format($owed['interest']), AuditLog::where('action', 'RESTRUCTURE')->value('summary'));
    }

    public function test_interest_paid_ahead_is_taken_off_the_new_installments(): void
    {
        // The first two installments on the first day: 60,000 of interest for time that has not come.
        app(RepaymentService::class)->record($this->loan, 260000, today(), 'Cash');

        $this->restructure(['new_interest_rate' => 10, 'new_tenor' => 2])->assertSessionHasNoErrors();

        $new = $this->loan->fresh()->schedules()->where('balance', '>', 0)->get();
        $this->assertSame(100000.0, (float) $new->sum('principal'));
        // 100,000 for two months would cost 20,000, and 60,000 was already paid.
        $this->assertSame(0.0, (float) $new->sum('interest'));
    }

    public function test_new_terms_may_not_cost_more_or_run_for_ever(): void
    {
        $this->restructure(['new_interest_rate' => 11])->assertSessionHasErrors('new_interest_rate');
        $this->restructure(['new_tenor' => 121])->assertSessionHasErrors('new_tenor');
        $this->assertSame(0, $this->loan->restructures()->count());
    }

    public function test_a_frozen_loan_waits(): void
    {
        $this->loan->update(['frozen_on' => today(), 'freeze_reason' => 'Court']);

        $this->restructure()->assertForbidden();
        $this->get(route('loans.restructures', $this->loan))->assertOk()->assertSee('This loan is frozen');
    }

    public function test_the_page_shows_what_goes_along(): void
    {
        $this->travel(70)->days();

        $this->get(route('loans.restructures', $this->loan))->assertOk()->assertSee('Interest not paid')->assertSee('Late charges');
    }
}
