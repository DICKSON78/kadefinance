<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\VicobaFundLedger;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AppDashboardTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_insurance_counts_only_paid_out_loans_of_the_institution(): void
    {
        $institution = $this->createInstitution();
        $this->createDisbursedLoan($institution, ['insurance_fee' => 3000, 'disbursement_date' => today()]);
        $product = ['product_id' => $this->createLoanProduct($institution, ['code' => 'NOINS'])->id];
        $this->createDisbursedLoan($institution, [...$product, 'insurance_fee' => 0]);
        $this->createLoan($institution, [...$product, 'insurance_fee' => 9000]);
        $this->createDisbursedLoan($this->createInstitution('OTH'), ['insurance_fee' => 7000]);
        $this->actingAs($this->createStaff($institution, 'Accountant'));

        $this->get(route('insurance.index'))->assertOk()
            ->assertViewHas('fees', 3000.0)
            ->assertViewHas('averageRate', 1.0)
            ->assertViewHas('coveredLoans', 1)
            ->assertViewHas('coverage', 50.0)
            ->assertViewHas('monthlyFees', fn ($months) => $months->count() === 6 && $months->last() === 3000.0);
        $this->get(route('insurance.loans'))->assertViewHas('loans', fn ($loans) => $loans->total() === 1);
        $this->get(route('insurance.loans', ['cover' => 'none']))->assertViewHas('loans', fn ($loans) => $loans->total() === 1);
    }

    public function test_cashier_cannot_open_insurance(): void
    {
        $this->actingAs($this->createStaff($this->createInstitution(), 'Cashier'))->get(route('insurance.index'))->assertForbidden();
    }

    public function test_vicoba_money_falls_in_the_month_of_its_meeting(): void
    {
        $institution = $this->createInstitution();
        $group = Group::create(['name' => 'Umoja', 'code' => 'VG-1', 'institution_id' => $institution->id, 'is_vicoba' => true, 'is_active' => true, 'cycle_status' => 'Active', 'cycle_number' => 1]);
        $meeting = $group->meetings()->create(['institution_id' => $institution->id, 'meeting_no' => 'M1', 'meeting_date' => today()->startOfMonth()->subMonths(2), 'status' => 'Closed']);
        VicobaFundLedger::create(['institution_id' => $institution->id, 'group_id' => $group->id, 'meeting_id' => $meeting->id, 'type' => 'Share', 'direction' => 'in', 'amount' => 5000]);
        VicobaFundLedger::create(['institution_id' => $institution->id, 'group_id' => $group->id, 'type' => 'Adjustment', 'direction' => 'out', 'amount' => 700]);
        $this->actingAs($this->createStaff($institution, 'Director'));

        $this->get(route('vicoba.index'))->assertOk()
            ->assertViewHas('moneyIn', fn ($months) => $months->values()->all() === [0.0, 0.0, 0.0, 5000.0, 0.0, 0.0])
            ->assertViewHas('moneyOut', fn ($months) => $months->last() === 700.0);
        $this->get(route('vicoba.show', $group))->assertOk();
    }

    /** @return array<string, array{int|float, string}> */
    public static function amounts(): array
    {
        return ['units' => [950, 'TZS 950'], 'thousands' => [12500, 'TZS 12.5K'], 'millions' => [19800000, 'TZS 19.80M'], 'billions' => [2.5e9, 'TZS 2.50B'], 'negative' => [-12500, 'TZS -12.5K']];
    }

    #[DataProvider('amounts')]
    public function test_headline_amounts_are_shortened(int|float $amount, string $expected): void
    {
        $this->assertSame($expected, Money::short($amount));
    }
}
