<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\User;
use App\Services\LoanScheduleCalculator;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Who may borrow, who may stand for them, and what is written down about it. */
class LendingRulesTest extends TestCase
{
    use CreatesLendingData;
    use RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    private function person(array $changes = []): array
    {
        return [...['first_name' => 'Neema', 'last_name' => 'Said', 'gender' => 'Female', 'phone' => '0755 000 111'], ...$changes];
    }

    private function apply(Client $client, array $changes = [])
    {
        $product = LoanProduct::first() ?? $this->createLoanProduct($this->institution);

        return $this->post(route('loans.store'), ['product_id' => $product->id, 'client_id' => $client->id, 'applied_amount' => 300000, 'tenor' => 3, 'payout_method' => 'Cash', ...$changes]);
    }

    public function test_one_id_number_belongs_to_one_client_however_it_is_written(): void
    {
        $this->post(route('clients.store'), $this->person(['id_type' => 'NIDA', 'id_number' => '19870101-12345-00001-22']))->assertSessionHasNoErrors();

        $this->post(route('clients.store'), $this->person(['first_name' => 'Other', 'phone' => '0755000222', 'id_type' => 'NIDA', 'id_number' => '19870101 12345 0000122']))->assertSessionHasErrors('id_number');

        $client = Client::sole();
        $this->put(route('clients.update', $client), $this->person(['id_number' => '19870101-12345-00001-22', 'phone' => '0755000333']))->assertSessionHasNoErrors();
        $this->assertStringContainsString('phone 0755 000 111 to 0755000333', AuditLog::where('action', 'UPDATE')->latest('id')->value('summary'));
    }

    public function test_the_same_phone_is_only_pointed_out(): void
    {
        $this->post(route('clients.store'), $this->person());

        $this->post(route('clients.store'), $this->person(['first_name' => 'Asha', 'phone' => '+255755000111']))->assertSessionHasNoErrors();

        $this->assertStringContainsString('Neema Said', session('success'));
        $this->assertSame(2, Client::count());
    }

    public function test_another_institution_may_have_the_same_person(): void
    {
        $this->post(route('clients.store'), $this->person(['id_number' => 'A123']))->assertSessionHasNoErrors();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));

        $this->post(route('clients.store'), $this->person(['id_number' => 'A123']))->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Note', session('success'));
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function impossible(): array
    {
        return [
            'born tomorrow' => [['date_of_birth' => '2999-01-01'], 'date_of_birth'],
            'phone of letters' => [['phone' => 'not a phone'], 'phone'],
            'phone too short' => [['phone' => '0712'], 'phone'],
        ];
    }

    #[DataProvider('impossible')]
    public function test_impossible_answers_are_refused(array $changes, string $field): void
    {
        $this->post(route('clients.store'), $this->person($changes))->assertSessionHasErrors($field);
    }

    public function test_a_minor_may_be_a_client_and_cannot_borrow(): void
    {
        $this->post(route('clients.store'), $this->person(['date_of_birth' => today()->subYears(18)->addDay()->toDateString()]))->assertSessionHasNoErrors();
        $client = Client::sole();

        $this->apply($client)->assertSessionHasErrors('client_id');
        $client->update(['date_of_birth' => today()->subYears(18)]);
        $this->apply($client)->assertSessionHasNoErrors();
        $this->assertSame(1, Loan::count());
    }

    public function test_a_client_who_is_not_active_cannot_borrow(): void
    {
        $client = $this->createClient($this->institution);
        $client->update(['is_active' => false]);

        $this->apply($client)->assertSessionHasErrors('client_id');
        $this->getJson(route('loans.borrowers', ['q' => 'Bob']))->assertOk()->assertExactJson([]);
    }

    public function test_borrowers_are_found_by_name_phone_and_number_inside_the_institution(): void
    {
        $client = $this->createClient($this->institution);
        $this->createClient($this->createInstitution('OTH'));

        foreach (['client bob', '712345', $client->client_no] as $text) {
            $this->assertSame([(string) $client->id], $this->getJson(route('loans.borrowers', ['q' => $text]))->assertOk()->json('*.id'));
        }
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->getJson(route('loans.borrowers'))->assertForbidden();
    }

    public function test_the_borrower_and_one_person_twice_cannot_guarantee(): void
    {
        $client = $this->createClient($this->institution);
        $same = Guarantor::create(['first_name' => 'Bob', 'last_name' => 'Client', 'phone' => '+255 712 345 678', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $other = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'Ali', 'phone' => '0711111111', 'institution_id' => $this->institution->id, 'is_active' => true]);

        $this->apply($client, ['guarantor1_id' => $same->id])->assertSessionHasErrors('guarantor1_id');
        $this->apply($client, ['guarantor1_id' => $other->id, 'guarantor2_id' => $other->id])->assertSessionHasErrors('guarantor2_id');
        $this->apply($client, ['guarantor1_id' => $other->id])->assertSessionHasNoErrors();
    }

    public function test_a_cashier_does_not_follow_a_loan(): void
    {
        $client = $this->createClient($this->institution);

        $this->apply($client, ['loan_officer_id' => $this->createStaff($this->institution, 'Cashier')->id])->assertSessionHasErrors('loan_officer_id');
        $this->apply($client, ['loan_officer_id' => $this->createStaff($this->institution, 'Loan Officer')->id])->assertSessionHasNoErrors();
    }

    public function test_a_loan_is_not_paid_out_before_it_was_asked_for(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Approved', 'application_date' => today(), 'disbursement_date' => null]);

        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->subDay()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasErrors('general');
        $this->assertSame('Approved', $loan->fresh()->status);
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
    }

    public function test_the_number_of_a_bank_or_phone_payment_is_asked_for_and_taken_once(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $other = $this->createDisbursedLoan($this->institution, ['product_id' => $loan->product_id]);
        $pay = fn (Loan $loan, array $more = []) => $this->post(route('loans.repay', $loan), ['amount' => 10000, 'payment_method' => 'Mobile_Money', 'payment_date' => today()->toDateString(), ...$more]);

        $pay($loan)->assertSessionHasErrors('reference');
        $pay($loan, ['reference' => 'qx12ab'])->assertSessionHasNoErrors();
        $pay($other, ['reference' => 'QX12AB '])->assertSessionHasErrors('general');
        $pay($loan, ['payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertSame(['QX12AB', null], LoanRepayment::orderBy('id')->pluck('reference')->all());

        // Once it was reversed the money can be recorded where it belongs.
        app(RepaymentService::class)->reverse(LoanRepayment::firstWhere('reference', 'QX12AB'), 'Wrong loan', $this->director->id);
        $pay($other, ['reference' => 'QX12AB'])->assertSessionHasNoErrors();
    }

    public function test_a_payment_has_a_receipt_for_its_own_institution(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $payment = app(RepaymentService::class)->record($loan, 50000, today(), 'Cash');

        $this->assertStringStartsWith('%PDF', $this->get(route('loans.repayments.receipt', $payment->id))->assertOk()->getContent());
        app(RepaymentService::class)->reverse($payment, 'Mistake', $this->director->id);
        $this->get(route('loans.repayments.receipt', $payment->id))->assertOk();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('loans.repayments.receipt', $payment->id))->assertNotFound();
    }

    public function test_a_product_keeps_to_figures_that_make_sense_and_its_changes_are_written_down(): void
    {
        $product = $this->createLoanProduct($this->institution, ['min_amount' => 50000, 'max_amount' => 1000000, 'min_duration' => 1, 'max_duration' => 12, 'duration_unit' => 'months', 'penalty_type' => 'percentage', 'processing_fee_pct' => 1]);
        $values = ['name' => 'Group Loan', 'interest_method' => 'flat', 'interest_rate' => 10, 'rate_frequency' => 'monthly', 'min_amount' => 50000, 'max_amount' => 1000000, 'min_duration' => 1, 'max_duration' => 12];

        foreach (['processing_fee_pct' => 60, 'insurance_pct' => 60, 'interest_rate' => 101, 'max_duration' => 121] as $field => $value) {
            $this->put(route('loans.products.update', $product), [$field => $value] + $values)->assertSessionHasErrors($field);
        }
        $this->put(route('loans.products.update', $product), ['interest_rate' => 8, 'processing_fee_pct' => 1] + $values)->assertSessionHasNoErrors();
        $this->assertStringContainsString('interest rate 10', AuditLog::where('entity_type', 'LoanProduct')->latest('id')->value('summary'));
    }

    public function test_daily_and_two_week_loans_are_counted_and_paid_out(): void
    {
        $this->travelTo('2027-03-01 09:00:00'); // A Monday.
        foreach (['fortnights' => ['2027-03-15', '2027-03-29', '2027-04-12'], 'days' => ['2027-03-02', '2027-03-03', '2027-03-04']] as $unit => $dates) {
            $product = $this->createLoanProduct($this->institution, ['duration_unit' => $unit, 'code' => $unit]);
            $loan = $this->createLoan($this->institution, ['product_id' => $product->id, 'tenor_unit' => $unit, 'status' => 'Approved', 'application_date' => today(), 'disbursement_date' => null]);
            $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasNoErrors();

            $rows = $loan->fresh()->schedules()->orderBy('installment_no')->get();
            $this->assertSame($dates, $rows->map(fn ($row) => $row->due_date->toDateString())->all(), $unit);
        }
        $rate = fn (string $unit) => app(LoanScheduleCalculator::class)->periodRate(['interest_rate' => 10, 'rate_frequency' => 'monthly', 'tenor' => 3, 'tenor_unit' => $unit]);
        $this->assertEqualsWithDelta(1.2 / 26, $rate('fortnights'), 0.000001);
        $this->assertEqualsWithDelta(1.2 / 365, $rate('days'), 0.000001);
    }

    public function test_a_daily_loan_rests_on_the_days_nobody_works(): void
    {
        $this->travelTo('2027-03-05 09:00:00'); // A Friday.
        $this->post(route('working_days.update'), ['days' => [1, 2, 3, 4, 5, 6], 'move' => 'next'])->assertSessionHasNoErrors();
        $loan = $this->createLoan($this->institution, ['tenor_unit' => 'days', 'status' => 'Approved', 'application_date' => today(), 'disbursement_date' => null]);

        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasNoErrors();

        $this->assertSame(['2027-03-06', '2027-03-08', '2027-03-09'], $loan->fresh()->schedules()->orderBy('installment_no')->get()->map(fn ($row) => $row->due_date->toDateString())->all());
    }

    public function test_lists_ask_the_database_as_often_for_many_loans_as_for_one(): void
    {
        $first = $this->createDisbursedLoan($this->institution);
        $this->get(route('loans.index')); // The first page of a session asks a little more.
        $count = function (string $page): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get(route($page))->assertOk();

            return count(DB::getQueryLog());
        };
        $before = [$count('loans.index'), $count('loans.active'), $count('loans.disbursements')];
        foreach (range(1, 6) as $n) {
            $this->createDisbursedLoan($this->institution, ['product_id' => $first->product_id]);
        }
        $after = [$count('loans.index'), $count('loans.active'), $count('loans.disbursements')];

        $this->assertSame($before, $after);
        $this->assertLessThan(80, max($after));
    }

    public function test_the_page_of_waiting_loans_is_one(): void
    {
        $this->get('/loans/pending')->assertRedirect(route('loans.applications'));
    }
}
