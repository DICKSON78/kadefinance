<?php

namespace Tests\Feature;

use App\Models\Collateral;
use App\Models\CollateralType;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class RegisterCardsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_the_collateral_cards_count_held_items_and_every_loan_they_secure(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Director'));
        $product = $this->createLoanProduct($institution);
        [$first, $second, $open] = [$this->createDisbursedLoan($institution, ['product_id' => $product->id]), $this->createDisbursedLoan($institution, ['product_id' => $product->id]), $this->createDisbursedLoan($institution, ['product_id' => $product->id])];
        $type = CollateralType::firstOrCreate(['code' => 'VEH'], ['name' => 'Vehicle', 'is_active' => true]);
        $item = fn (string $status, float $value): Collateral => $first->collaterals()->create(['institution_id' => $institution->id, 'collateral_type_id' => $type->id, 'description' => 'Item', 'value' => $value, 'status' => $status]);
        $item('Active', 3_000_000)->otherLoans()->attach($second);
        $item('Active', 1_000_000);
        $item('Released', 9_000_000);

        $page = $this->get(route('loans.collaterals'))->assertOk()->assertSee('1 released, 0 sold')->assertSee('Of 3 open loans');

        $this->assertEquals([4_000_000, 2, 2, 3], [$page->viewData('heldValue'), $page->viewData('held')->count(), $page->viewData('secured'), $page->viewData('openLoans')]);
        $this->assertNotSame($open->id, $first->id);
        foreach (['loans.repayments', 'loans.refunds', 'savings.standing_orders', 'accounting.expenses', 'accounting.branch_cash', 'accounting.reconciliation.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_lists_have_four_cards_that_each_explain_their_figure(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Director'));
        $product = $this->createLoanProduct($institution);
        $loan = $this->createDisbursedLoan($institution, ['product_id' => $product->id]);
        $names = ['accounting.journals', 'users.index', 'clients.guarantors', 'clients.groups', 'clients.moves', 'hr.staff.index', 'loans.applications', 'loans.pending', 'loans.active', 'loans.completed', 'loans.disbursements', 'loans.pauses', 'insurance.loans', 'savings.dividends', 'credit.monitor', 'compliance.dormant', 'compliance.str', 'approvals.index', 'admin.audit', 'crm.tasks', 'reports.loan_product_performance', 'vicoba.groups'];

        foreach ($names as $name) {
            $cards = $this->get(route($name))->assertOk()->viewData('cards');
            $this->assertCount(4, $cards, $name);
            foreach ($cards as [, , $value, $hint]) {
                $this->assertNotSame('', trim($value), $name);
                $this->assertNotSame('', trim($hint), $name);
            }
        }

        $active = $this->get(route('loans.active'))->viewData('cards');
        $this->assertSame(['1', 'For 1 client'], [$active[0][2], $active[0][3]]);
        $this->assertSame(Money::short($loan->fresh()->disbursed_amount), $active[1][2]);
    }

    public function test_cards_do_not_count_the_records_of_another_institution(): void
    {
        $other = $this->createInstitution('OTH');
        $this->createDisbursedLoan($other);
        Tenant::clear();
        $mine = $this->createInstitution('MINE');
        $this->actingAs($this->createStaff($mine, 'Director'));

        $this->assertSame('0', $this->get(route('loans.active'))->assertOk()->viewData('cards')[0][2]);
        $this->assertSame('1', $this->get(route('users.index'))->assertOk()->viewData('cards')[0][2]);
    }
}
