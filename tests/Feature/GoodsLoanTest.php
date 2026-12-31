<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CollateralType;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\MoneySending;
use App\Models\SupplierBill;
use App\Models\User;
use App\Models\Vendor;
use App\Services\AuditChecks;
use App\Services\LoanPayouts;
use App\Support\ReportPeriod;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class GoodsLoanTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Vendor $vendor;

    private LoanProduct $product;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-10 10:00');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->director = $this->createStaff($this->institution, 'Director'));
        $this->vendor = Vendor::create(['name' => 'Kariakoo Motors', 'payout_method' => 'Bank', 'payout_provider' => 'crdb', 'payout_account' => '0150999888777', 'payout_name' => 'Kariakoo Motors Ltd']);
        $this->product = $this->createLoanProduct($this->institution, ['processing_fee_pct' => 2]);
        $this->client = $this->createClient($this->institution);
    }

    /** @return array<string, mixed> */
    private function application(array $changes = []): array
    {
        return ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'applied_amount' => 2000000, 'tenor' => 3, 'gives' => 'Goods', 'vendor_id' => $this->vendor->id,
            'goods' => [['description' => 'Motorcycle', 'quantity' => 1, 'unit_price' => 2500000, 'serial_no' => 'CH-77'], ['description' => 'Helmet', 'quantity' => 2, 'unit_price' => 50000]], ...$changes];
    }

    private function approved(array $changes = []): Loan
    {
        $this->post(route('loans.store'), $this->application($changes))->assertSessionHasNoErrors();
        $loan = Loan::latest('id')->first();
        $loan->update(['status' => 'Approved']);

        return $loan;
    }

    /** @return array<string, string> */
    private function toVendor(string $reference = 'FT1'): array
    {
        return ['disbursement_date' => '2026-07-10', 'payment_method' => 'Bank', 'payout_reference' => $reference];
    }

    public function test_the_loan_cannot_be_more_than_the_goods_and_needs_a_seller(): void
    {
        $this->post(route('loans.store'), $this->application(['applied_amount' => 2700000]))->assertSessionHasErrors('applied_amount');
        $this->post(route('loans.store'), $this->application(['vendor_id' => null]))->assertSessionHasErrors('vendor_id');
        $this->post(route('loans.store'), $this->application(['goods' => []]))->assertSessionHasErrors('goods');
        $this->vendor->update(['is_active' => false]);
        $this->post(route('loans.store'), $this->application())->assertSessionHasErrors('vendor_id');

        $this->product->update(['gives' => 'Money']);
        $this->post(route('loans.store'), $this->application())->assertSessionHasErrors('gives');
        $this->assertDatabaseCount('loans', 0);
    }

    public function test_the_seller_is_paid_instead_of_the_borrower(): void
    {
        $loan = $this->approved();
        $this->assertSame([2, 'crdb', '0150999888777'], [$loan->goods()->count(), $loan->payout_provider, $loan->payout_account]);

        $this->post(route('loans.disburse', $loan), $this->toVendor())->assertSessionHasNoErrors();

        $this->assertJournal(['1500' => 2000000, '1100' => -1960000, '4200' => -40000], 'loan_disbursement', $loan->id);
        $sent = MoneySending::sole();
        $this->assertSame([$this->vendor->id, '0150999888777', 1960000.0], [$sent->vendor_id, $sent->account_no, $sent->amount]);

        // The same seller is paid for the next borrower too, without anything to explain.
        $this->client = $this->createClient($this->institution);
        $this->post(route('loans.disburse', $this->approved()), $this->toVendor('FT2'))->assertSessionHasNoErrors();
        $this->assertCount(0, app(AuditChecks::class)->run('shared_account', $this->institution->id, new ReportPeriod(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31'))));
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Motorcycle')->assertSee('Kariakoo Motors');
        $this->get(route('loans.goods.note', $loan))->assertOk();
        $this->get(route('loans.agreement', $loan))->assertOk();
        $this->get(route('loans.vendors'))->assertOk()->assertSee('Kariakoo Motors');
        $this->get(route('loans.vendors.show', $this->vendor))->assertOk()->assertSee('Motorcycle');
    }

    public function test_money_sent_to_an_account_that_is_not_the_sellers_has_to_be_explained(): void
    {
        $loan = $this->approved();

        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', ...$this->toBank()])->assertSessionHasErrors('payout_note');
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_a_seller_who_waits_becomes_a_bill_that_goes_away_with_the_payout(): void
    {
        $loan = $this->approved();
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', 'payment_method' => 'On_Credit'])->assertSessionHasNoErrors();

        $bill = SupplierBill::sole();
        $this->assertSame([1960000.0, $loan->id, 'Kariakoo Motors'], [$bill->amount, $bill->loan_id, $bill->supplier]);
        $this->assertSame(-1960000.0, $this->balance('2310'));
        $this->assertDatabaseCount('money_sendings', 0);
        $this->post(route('accounting.bills.reverse', $bill), ['reason' => 'x'])->assertStatus(409);

        $this->post(route('accounting.bills.pay', $bill), ['amount' => 960000, 'paid_on' => '2026-07-10', 'payment_method' => 'Bank', 'reference_no' => 'A'])->assertSessionHasNoErrors();
        $this->assertSame(-1000000.0, $this->balance('2310'));
        $this->post(route('loans.undo_payout', $loan), ['reason' => 'Mistake'])->assertSessionHasErrors('general');
        $this->assertSame('Disbursed', $loan->fresh()->status);

        $this->client = $this->createClient($this->institution);
        $second = $this->approved();
        $this->post(route('loans.disburse', $second), ['disbursement_date' => '2026-07-10', 'payment_method' => 'On_Credit'])->assertSessionHasNoErrors();
        $this->post(route('loans.undo_payout', $second), ['reason' => 'Mistake'])->assertSessionHasNoErrors();
        $this->assertNotNull(SupplierBill::where('loan_id', $second->id)->sole()->reversed_at);
        $this->assertSame(-1000000.0, $this->balance('2310'));
    }

    public function test_only_a_loan_of_goods_can_wait_for_its_money(): void
    {
        $loan = $this->createLoan($this->institution, ['product_id' => $this->product->id, 'status' => 'Approved']);
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', 'payment_method' => 'On_Credit'])->assertSessionHasErrors('payment_method');

        $this->expectException(\DomainException::class);
        app(LoanPayouts::class)->payOut($loan, Carbon::parse('2026-07-10'), 'On_Credit', $this->director->id);
    }

    public function test_somebody_who_did_not_pay_the_seller_confirms_the_goods(): void
    {
        $loan = $this->approved();
        $this->post(route('loans.disburse', $loan), $this->toVendor())->assertSessionHasNoErrors();
        $seen = ['goods' => $loan->goods()->pluck('id')->all(), 'delivered_on' => '2026-07-10', 'received_by' => 'Bob Client'];
        $period = new ReportPeriod(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31'));

        $this->post(route('loans.goods.deliver', $loan), $seen)->assertSessionHasErrors('general');
        $this->assertCount(1, app(AuditChecks::class)->run('goods', $this->institution->id, $period));

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('loans.goods.deliver', $loan), $seen)->assertSessionHasNoErrors();
        $this->assertSame(0, $loan->goods()->whereNull('delivered_on')->count());
        $this->assertCount(0, app(AuditChecks::class)->run('goods', $this->institution->id, $period));

        // Goods that are out cannot be forgotten by taking the payout back.
        $this->actingAs($this->director)->post(route('loans.undo_payout', $loan), ['reason' => 'x'])->assertSessionHasErrors('general');
        $this->post(route('loans.goods.back', $loan->goods()->first()), ['reason' => 'Returned'])->assertSessionHasNoErrors();
        $this->assertSame(1, $loan->goods()->whereNull('delivered_on')->count());
    }

    public function test_an_item_can_be_held_once_as_collateral(): void
    {
        $loan = $this->approved();
        $type = CollateralType::create(['name' => 'Vehicle', 'code' => 'VEH', 'is_active' => true]);
        $good = $loan->goods()->first();

        $this->post(route('loans.goods.hold', $good), ['collateral_type_id' => $type->id])->assertSessionHasNoErrors();
        $this->post(route('loans.goods.hold', $good), ['collateral_type_id' => $type->id])->assertSessionHasErrors('general');
        $this->assertSame(2500000.0, (float) $loan->collaterals()->sole()->value);
    }

    public function test_a_seller_belongs_to_one_institution_and_only_some_may_change_them(): void
    {
        $other = $this->createInstitution('OTH');
        $this->actingAs($this->createStaff($other, 'Director'))->get(route('loans.vendors.show', $this->vendor))->assertNotFound();

        $data = ['name' => 'Kariakoo Motors', 'payout_method' => 'Mobile_Money', 'payout_provider' => 'mpesa', 'payout_account' => '0754123456', 'payout_name' => 'K', 'is_active' => 1];
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->put(route('loans.vendors.update', $this->vendor), $data)->assertForbidden();
        $this->actingAs($this->director)->put(route('loans.vendors.update', $this->vendor), $data)->assertSessionHasNoErrors();
        $this->assertSame('Mobile_Money', $this->vendor->fresh()->payout_method);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'Vendor', 'action' => 'UPDATE']);
    }

    private function balance(string $code): float
    {
        return round((float) \DB::table('journal_entry_lines')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->where('coas.code', $code)->where('coas.institution_id', $this->institution->id)->where('journal_entries.status', 'Posted')->selectRaw('SUM(debit - credit) as amount')->value('amount'), 2);
    }
}
