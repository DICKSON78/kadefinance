<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanPageTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution);
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    public function test_the_schedule_statement_shows_what_is_paid_and_what_is_left(): void
    {
        app(RepaymentService::class)->record($this->loan, 180000, today(), 'Cash');
        $schedules = $this->loan->schedules()->get();

        $this->get(route('loans.show', $this->loan))
            ->assertOk()
            ->assertSeeInOrder([
                'Repayment schedule', $this->institution->name, $this->loan->client->full_name,
                'Paid so far', '180,000', 'Balance due', number_format($schedules->sum('balance')),
            ]);
    }

    public function test_every_payment_is_listed(): void
    {
        foreach (range(1, 10) as $amount) {
            app(RepaymentService::class)->record($this->loan, 1000 + $amount, today(), 'Cash');
        }

        $response = $this->get(route('loans.show', $this->loan))->assertOk();

        foreach ($this->loan->repayments()->pluck('payment_no') as $receipt) {
            $response->assertSee($receipt);
        }
    }

    public function test_a_loan_without_a_schedule_says_so(): void
    {
        $this->loan->schedules()->delete();

        $this->get(route('loans.show', $this->loan))
            ->assertOk()
            ->assertSee('No schedule yet')
            ->assertDontSee('Balance due');
    }
}
