<?php

namespace Tests\Feature;

use App\Models\Collateral;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanLifecycleTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
    }

    private function application(LoanProduct $product, array $data = []): array
    {
        return ['product_id' => $product->id, 'client_id' => $this->createClient($this->institution)->id, 'applied_amount' => 300000, 'tenor' => 3, 'payout_method' => 'Cash', ...$data];
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string}> */
    public static function outsideTheProduct(): array
    {
        return [
            'below the minimum amount' => [['min_amount' => 500000], [], 'applied_amount'],
            'above the maximum amount' => [['max_amount' => 200000], [], 'applied_amount'],
            'too short' => [['min_duration' => 6], [], 'tenor'],
            'too long' => [['max_duration' => 2], [], 'tenor'],
            'grace as long as the tenure' => [['grace_period_principal' => 3], [], 'tenor'],
            'without a guarantor' => [['requires_guarantors' => 1], [], 'guarantor1_id'],
        ];
    }

    #[DataProvider('outsideTheProduct')]
    public function test_application_outside_the_product_is_refused(array $product, array $data, string $field): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))
            ->post(route('loans.store'), $this->application($this->createLoanProduct($this->institution, $product), $data))
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('loans', 0);
    }

    public function test_the_same_guarantor_does_not_count_twice(): void
    {
        $guarantor = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'J', 'phone' => '0711111111', 'id_type' => 'NIDA', 'id_number' => '1', 'institution_id' => $this->institution->id]);
        $product = $this->createLoanProduct($this->institution, ['requires_guarantors' => 2]);

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))
            ->post(route('loans.store'), $this->application($product, ['guarantor1_id' => $guarantor->id, 'guarantor2_id' => $guarantor->id]))
            ->assertSessionHasErrors('guarantor2_id');
    }

    public function test_loan_keeps_its_terms_when_the_product_changes(): void
    {
        $product = $this->createLoanProduct($this->institution, ['interest_rate' => 24, 'rate_frequency' => 'annually', 'penalty_rate' => 5]);
        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('loans.store'), $this->application($product))->assertSessionHasNoErrors();
        $product->update(['interest_rate' => 60, 'penalty_rate' => 50]);
        $loan = Loan::sole();

        $this->post(route('loans.approve', $loan));
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-01'])->assertSessionHasNoErrors();

        // 24% a year on 300,000 is 6,000 a month.
        $this->assertSame([6000.0, 6000.0, 6000.0], $loan->schedules()->pluck('interest')->map(fn ($v) => (float) $v)->all());
        $this->assertSame(5.0, (float) $loan->fresh()->penalty_rate);
    }

    public function test_weekly_loan_falls_due_every_week(): void
    {
        $product = $this->createLoanProduct($this->institution, ['duration_unit' => 'weeks', 'interest_rate' => 1, 'rate_frequency' => 'monthly']);
        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('loans.store'), $this->application($product))->assertSessionHasNoErrors();
        $loan = Loan::sole();

        $this->post(route('loans.approve', $loan));
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-01'])->assertSessionHasNoErrors();

        $this->assertSame(['2026-07-08', '2026-07-15', '2026-07-22'], $loan->schedules()->orderBy('installment_no')->get()->map(fn ($row) => $row->due_date->toDateString())->all());
        $this->assertSame('2026-07-22', $loan->fresh()->maturity_date->toDateString());
    }

    public function test_loan_cannot_be_disbursed_on_a_future_date(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Approved']);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))
            ->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-02'])->assertSessionHasErrors('disbursement_date');

        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_rejection_needs_a_reason(): void
    {
        $loan = $this->createLoan($this->institution);
        $this->actingAs($this->createStaff($this->institution, 'Director'));

        $this->post(route('loans.reject', $loan))->assertSessionHasErrors('notes');
        $this->assertSame('Pending', $loan->fresh()->status);

        $this->post(route('loans.reject', $loan), ['notes' => 'Income not proven'])->assertSessionHasNoErrors();
        $this->assertSame(['Rejected', 'Rejected: Income not proven'], [$loan->fresh()->status, $loan->fresh()->notes]);
    }

    public function test_secured_product_is_approved_only_with_collateral_which_stays_held_until_paid(): void
    {
        $loan = $this->createLoan($this->institution, ['product_id' => $this->createLoanProduct($this->institution, ['requires_collateral' => true])->id]);
        $this->actingAs($this->createStaff($this->institution, 'Director'));

        $this->post(route('loans.approve', $loan))->assertSessionHasErrors('general');
        $this->post(route('loans.collaterals.store', $loan), [
            'collateral_type_id' => DB::table('collateral_types')->where('code', 'VEHICLE')->value('id'), 'description' => 'Bajaji T 123 ABC', 'value' => 4000000,
        ])->assertSessionHasNoErrors();
        $this->post(route('loans.approve', $loan))->assertSessionHasNoErrors();
        $this->assertSame('Approved', $loan->fresh()->status);

        $collateral = Collateral::sole();
        $this->get(route('loans.collaterals'))->assertOk()->assertSee('Bajaji T 123 ABC');
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Bajaji T 123 ABC');
        $this->post(route('loans.collaterals.release', $collateral))->assertSessionHasErrors('general');

        $loan->update(['status' => 'Paid']);
        $this->post(route('loans.collaterals.release', $collateral))->assertSessionHasNoErrors();
        $this->assertSame('Released', $collateral->fresh()->status);
    }

    public function test_collateral_of_another_institution_is_out_of_reach(): void
    {
        $loan = $this->createLoan($this->institution);
        $collateral = $loan->collaterals()->create([
            'collateral_type_id' => DB::table('collateral_types')->value('id'), 'description' => 'Shamba Mbezi', 'value' => 1000,
            'status' => 'Active', 'institution_id' => $this->institution->id,
        ]);
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));

        $this->get(route('loans.collaterals'))->assertOk()->assertDontSee('Shamba Mbezi');
        $this->post(route('loans.collaterals.release', $collateral))->assertNotFound();
        $this->post(route('loans.collaterals.store', $loan), [])->assertNotFound();
    }

    public function test_loan_screens_and_agreement_open_at_every_stage(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $active = $this->createDisbursedLoan($this->institution);

        foreach ([route('loans.show', $active), route('loans.restructures', $active), route('loans.agreement', $active), route('loans.edit', $this->createLoan($this->institution, ['product_id' => $active->product_id])),
            route('loans.calculator', ['product_id' => $active->product_id, 'amount' => 300000, 'tenor' => 3])] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_product_with_impossible_limits_is_refused(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('loans.products.store'), [
            'name' => 'Bad', 'interest_method' => 'flat', 'interest_rate' => 3, 'rate_frequency' => 'monthly', 'duration_unit' => 'months', 'amortization_type' => 'equal_installments',
            'min_amount' => 500000, 'max_amount' => 100000, 'min_duration' => 6, 'max_duration' => 3, 'grace_period_principal' => 6,
        ])->assertSessionHasErrors(['max_amount', 'max_duration', 'grace_period_principal']);
    }
}
