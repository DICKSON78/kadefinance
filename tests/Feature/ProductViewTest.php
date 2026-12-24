<?php

namespace Tests\Feature;

use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ProductViewTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_cashier_can_view_a_savings_product_but_not_edit_it(): void
    {
        $institution = $this->createInstitution();
        $product = SavingsProduct::create(['name' => 'Junior', 'code' => 'JR', 'type' => 'savings', 'interest_rate' => 7, 'is_active' => true, 'institution_id' => $institution->id]);
        foreach (['Active' => 1500, 'Closed' => 0] as $status => $balance) {
            SavingsAccount::create(['account_no' => "SA-{$status}", 'client_id' => $this->createClient($institution)->id, 'product_id' => $product->id, 'balance' => $balance, 'status' => $status, 'opened_at' => now(), 'institution_id' => $institution->id]);
        }

        $this->actingAs($this->createStaff($institution, 'Cashier'));

        $this->get(route('savings.products'))->assertOk()
            ->assertSee(route('savings.products.show', $product))
            ->assertDontSee(route('savings.products.edit', $product));
        $this->get(route('savings.products.show', $product))->assertOk()
            ->assertSee('SA-Active')
            ->assertSee('TZS 1,500')
            ->assertViewHas('product', fn ($shown) => $shown->accounts_count === 2 && $shown->active_accounts_count === 1)
            ->assertDontSee(route('savings.products.edit', $product));
    }

    public function test_loan_product_view_shows_its_terms_and_open_debt(): void
    {
        $institution = $this->createInstitution();
        $loan = $this->createDisbursedLoan($institution);
        $this->createLoan($institution, ['product_id' => $loan->product_id]);

        $this->actingAs($this->createStaff($institution, 'Loan Officer'))
            ->get(route('loans.products.show', $loan->product_id))->assertOk()
            ->assertSee('10.00% per month, flat')
            ->assertSee($loan->loan_no)
            ->assertViewHas('activeLoans', 1)
            ->assertViewHas('outstanding', 390000.0)
            ->assertDontSee(route('loans.products.edit', $loan->product_id));
    }

    public function test_products_of_another_institution_are_not_found(): void
    {
        $other = $this->createInstitution('OTH');
        $loanProduct = $this->createLoanProduct($other);
        $savingsProduct = SavingsProduct::create(['name' => 'Theirs', 'code' => 'TH', 'type' => 'savings', 'interest_rate' => 1, 'is_active' => true, 'institution_id' => $other->id]);
        Tenant::clear();

        $this->actingAs($this->createStaff($this->createInstitution(), 'Director'));

        $this->get(route('loans.products.show', $loanProduct->id))->assertNotFound();
        $this->get(route('savings.products.show', $savingsProduct->id))->assertNotFound();
    }
}
