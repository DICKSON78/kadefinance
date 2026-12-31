<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CreditLine;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanSale;
use App\Models\User;
use App\Services\RepaymentService;
use App\Services\SalesLoans;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CreditLineTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Client $client;

    private LoanProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->client = $this->createClient($this->institution);
        $this->product = $this->createLoanProduct($this->institution, ['min_duration' => 1, 'max_duration' => 12]);
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $values */
    private function line(array $values = []): CreditLine
    {
        $this->post(route('loans.credit_lines.store'), $values + ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'limit_amount' => 1000000, 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-28', 'is_revolving' => 1])->assertSessionHasNoErrors();

        return CreditLine::latest('id')->first();
    }

    private function openLine(array $values = []): CreditLine
    {
        $line = $this->line($values);
        $this->post(route('loans.credit_lines.decide', $line), ['agreed' => 1])->assertSessionHasNoErrors();

        return $line->fresh();
    }

    private function draw(CreditLine $line, float $amount): ?Loan
    {
        $this->post(route('loans.credit_lines.draw', $line), ['amount' => $amount, 'tenor' => 2]);

        return Loan::latest('id')->first();
    }

    private function payOut(Loan $loan): Loan
    {
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), ...$this->toBank()])->assertSessionHasNoErrors();

        return $loan->fresh();
    }

    public function test_money_is_taken_in_parts_and_repaid_money_can_be_taken_again(): void
    {
        $line = $this->openLine();
        $first = $this->draw($line, 600000);
        $this->assertSame(['Approved', 400000.0], [$first->status, $line->fresh()->left()]);

        $this->post(route('loans.credit_lines.draw', $line), ['amount' => 500000, 'tenor' => 2])->assertSessionHasErrors('general');
        $this->assertSame(1, Loan::count());

        $first = $this->payOut($first);
        $this->assertJournal(['1500' => 600000, '1100' => -600000], 'loan_disbursement', $first->id);
        app(RepaymentService::class)->record($first, app(RepaymentService::class)->payoffAmount($first, today()), today(), 'Bank', null, $this->director->id);

        $this->assertSame(1000000.0, $line->fresh()->left());
    }

    public function test_a_line_used_once_does_not_fill_again(): void
    {
        $line = $this->openLine(['is_revolving' => 0]);
        $loan = $this->payOut($this->draw($line, 600000));
        app(RepaymentService::class)->record($loan, app(RepaymentService::class)->payoffAmount($loan, today()), today(), 'Bank', null, $this->director->id);

        $this->assertSame(400000.0, $line->fresh()->left());
    }

    public function test_nothing_is_taken_while_an_earlier_part_is_late_or_after_the_end(): void
    {
        $line = $this->openLine();
        $this->payOut($this->draw($line, 300000));

        $this->travelTo('2027-04-05 09:00:00');
        $this->post(route('loans.credit_lines.draw', $line), ['amount' => 100000, 'tenor' => 1])->assertSessionHasErrors('general');

        Loan::sole()->schedules()->update(['balance' => 0, 'status' => 'Paid']);
        $this->travelTo('2028-03-01 09:00:00');
        $this->post(route('loans.credit_lines.draw', $line), ['amount' => 100000, 'tenor' => 1])->assertSessionHasErrors('general');
        $this->assertSame(1, Loan::count());
    }

    public function test_a_lower_limit_stops_a_payout_and_is_remembered(): void
    {
        $line = $this->openLine();
        $loan = $this->draw($line, 600000);

        $this->post(route('loans.credit_lines.change', $line), ['limit_amount' => 500000, 'ends_on' => '2027-12-31', 'reason' => 'Sales fell'])->assertSessionHasNoErrors();

        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString()])->assertSessionHasErrors('general');
        $this->assertSame([1000000.0, 500000.0, 'Sales fell'], array_map(fn ($value) => is_numeric($value) ? (float) $value : $value, array_values($line->changes()->sole()->only(['limit_before', 'limit_after', 'reason']))));
        $this->get(route('loans.credit_lines.show', $line))->assertOk()->assertSee('Sales fell');
        $this->get(route('loans.credit_lines'))->assertOk()->assertSee($line->line_no);
    }

    public function test_an_officer_does_not_agree_to_their_own_line_and_strangers_do_not_see_it(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->actingAs($officer);
        $line = $this->line();
        $this->post(route('loans.credit_lines.decide', $line), ['agreed' => 1])->assertSessionHasErrors('general');
        $this->assertSame('Waiting', $line->fresh()->status);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('loans.credit_lines.decide', $line), ['agreed' => 1])->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('loans.credit_lines.show', $line))->assertNotFound();
    }

    private function salesLoan(): Loan
    {
        $this->product->update(['is_from_sales' => true, 'sales_share' => 10, 'interest_rate' => 20, 'rate_frequency' => 'once']);
        $this->post(route('loans.store'), ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'applied_amount' => 1000000, 'payout_method' => 'Cash', 'expected_sales' => 3000000])->assertSessionHasNoErrors();

        return Loan::sole();
    }

    public function test_a_loan_from_sales_runs_as_long_as_the_sales_need(): void
    {
        // 1,200,000 to repay, 300,000 a month from the sales.
        $loan = $this->salesLoan();

        $this->assertSame([4, 1200000.0, 300000.0], [$loan->tenor, (float) $loan->schedules->sum('total'), (float) $loan->schedules->first()->total]);
        $this->getJson(route('loans.schedule-preview', ['product_id' => $this->product->id, 'applied_amount' => 1000000, 'payout_method' => 'Cash', 'expected_sales' => 6000000]))->assertJson(['ok' => true, 'tenor' => 2, 'total_interest' => 200000]);
        $this->getJson(route('loans.schedule-preview', ['product_id' => $this->product->id, 'applied_amount' => 1000000, 'payout_method' => 'Cash', 'expected_sales' => 1000]))->assertJson(['ok' => false]);
    }

    public function test_reported_sales_say_what_to_collect_and_a_poor_month_is_marked(): void
    {
        $loan = $this->salesLoan();
        $loan->update(['status' => 'Approved']);
        $loan = $this->payOut($loan);
        $this->travelTo('2027-04-02 09:00:00');
        $send = fn () => $this->post(route('loans.sales.store', $loan), ['starts_on' => '2027-03-02', 'ends_on' => '2027-03-31', 'sales' => 2000000]);
        $send()->assertSessionHasNoErrors();
        $send()->assertSessionHasErrors('general');
        $this->assertSame([200000.0, 200000.0], [(float) LoanSale::sole()->due, app(SalesLoans::class)->due($loan->fresh())]);

        app(RepaymentService::class)->record($loan, 150000, today()->subDay(), 'Bank', null, $this->director->id);
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $check = $loan->salesChecks()->sole();
        $this->assertSame(['Breach', 300000.0, 150000.0], [$check->result, (float) $check->expected, (float) $check->received]);
        $this->assertSame(50000.0, app(SalesLoans::class)->due($loan->fresh()));
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Off course');
    }
}
