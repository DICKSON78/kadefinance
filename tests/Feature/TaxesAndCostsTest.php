<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\Document;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PrepaidCost;
use App\Models\RecurringEntry;
use App\Models\SupplierBill;
use App\Models\TaxPayment;
use App\Models\User;
use App\Models\Vendor;
use App\Models\WithheldTax;
use App\Services\MoneyAccounts;
use App\Services\TaxDesk;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Costs with their receipts and taxes, what is owed to the revenue authority, and the work that comes back every month. */
class TaxesAndCostsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-15 09:00:00');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->accountant = $this->createStaff($this->institution, 'Accountant'));
    }

    private function id(string $code): int
    {
        return Coa::where('code', $code)->where('institution_id', $this->institution->id)->value('id');
    }

    private function balance(string $code): float
    {
        return app(MoneyAccounts::class)->balances([$this->id($code)])[$this->id($code)] ?? 0.0;
    }

    /** @param  array<string, mixed>  $with */
    private function spend(array $with = []): TestResponse
    {
        return $this->post(route('accounting.expenses.store'), $with + [
            'description' => 'Office rent', 'amount' => 1000000, 'expense_date' => '2027-03-10', 'coa_id' => $this->id('6100'), 'payment_method' => 'Bank', 'payee' => 'Mama Neema',
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function bill(array $with = []): TestResponse
    {
        return $this->post(route('accounting.bills.store'), $with + [
            'supplier' => 'Kilimo Audit', 'bill_no' => 'INV-1', 'description' => 'Audit', 'coa_id' => $this->id('6200'), 'amount' => 1180000, 'bill_date' => '2027-03-01', 'due_date' => '2027-03-30',
        ]);
    }

    /** @param  array<string, mixed>  $with */
    private function rules(array $with): void
    {
        $this->post(route('accounting.taxes.rules'), $with + [
            'rates' => ['services' => 5, 'rent' => 10, 'commission' => 10, 'directors' => 15, 'abroad' => 15], 'vat_rates' => ['goods' => 3, 'services' => 6], 'fee_tax' => 'none',
        ])->assertSessionHasNoErrors();
    }

    public function test_tax_is_kept_back_from_rent_and_handed_over_with_a_certificate(): void
    {
        $this->spend(['withholding' => 'rent', 'tin' => '100-200-300'])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(1000000, $this->balance('6100'), 0.01);
        $this->assertEqualsWithDelta(-900000, $this->balance('1100'), 0.01);
        $row = WithheldTax::sole();
        $this->assertSame([1000000.0, 100000.0, 10.0], [$row->base, $row->amount, $row->rate]);
        $this->get(route('accounting.taxes'))->assertOk()->assertSee('07 Apr 2027')->assertSee('100,000');
        $this->get(route('accounting.withheld', ['month' => '2027-03']))->assertOk()->assertSee('Mama Neema')->assertSee('Certificate');
        $this->get(route('accounting.withheld.certificate', $row))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('accounting.withheld', ['export' => 'csv']))->assertOk();

        $pay = ['tax' => 'withholding', 'month' => '2027-03', 'payment_method' => 'Bank', 'paid_on' => '2027-03-15', 'reference' => '9912'];
        $this->post(route('accounting.taxes.pay'), $pay)->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-1000000, $this->balance('1100'), 0.01);
        $this->assertEqualsWithDelta(0, $this->balance('2520'), 0.01);
        $this->post(route('accounting.taxes.pay'), $pay)->assertSessionHasErrors('general');

        $this->post(route('accounting.taxes.reverse', TaxPayment::sole()), ['reason' => 'Wrong bank'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(-900000, $this->balance('1100'), 0.01);
        $this->assertEqualsWithDelta(100000, app(TaxDesk::class)->months($this->institution->id, 'withholding')->sole()['owed'], 0.01);
    }

    public function test_an_expense_taken_back_is_no_longer_owed_to_the_tax_office(): void
    {
        $this->spend(['withholding' => 'rent', 'expense_date' => '2027-02-10']);
        $this->post(route('accounting.expenses.reverse', Expense::sole()), ['reason' => 'Written twice'])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(0, $this->balance('1100') + $this->balance('2520') + $this->balance('6100'), 0.01);
        $this->assertSame(0.0, app(TaxDesk::class)->months($this->institution->id, 'withholding')->sum('owed'));
        $this->get(route('accounting.withheld.certificate', WithheldTax::where('amount', '>', 0)->sole()))->assertNotFound();
        $this->get(route('accounting.withheld'))->assertOk()->assertSee('Taken back');
    }

    public function test_tax_handed_over_already_lowers_the_next_payment_when_the_expense_is_taken_back(): void
    {
        $this->spend(['withholding' => 'rent', 'expense_date' => '2027-02-10']);
        $this->post(route('accounting.taxes.pay'), ['tax' => 'withholding', 'month' => '2027-02', 'payment_method' => 'Bank', 'paid_on' => '2027-03-05'])->assertSessionHasNoErrors();
        $this->post(route('accounting.expenses.reverse', Expense::sole()), ['reason' => 'Not ours']);
        $this->spend(['withholding' => 'rent', 'amount' => 3000000]);

        $this->assertEqualsWithDelta(200000, app(TaxDesk::class)->months($this->institution->id, 'withholding')->firstWhere('month', '2027-03')['owed'], 0.01);
    }

    public function test_the_name_is_asked_when_tax_is_kept_back_and_vat_cannot_be_more_than_its_share(): void
    {
        $this->spend(['withholding' => 'rent', 'payee' => ''])->assertSessionHasErrors('payee');
        $this->spend(['vat' => 300000])->assertSessionHasErrors('vat');
        $this->assertDatabaseCount('expenses', 0);
    }

    public function test_one_bank_slip_is_not_two_expenses_unless_somebody_says_so(): void
    {
        $this->spend(['reference_no' => 'FT1'])->assertSessionHasNoErrors();
        $this->spend(['reference_no' => 'FT1'])->assertSessionHasErrors('reference_no');
        $this->followingRedirects()->from(route('accounting.expenses'))->spend(['reference_no' => 'FT1'])->assertOk()->assertSee('One payment covers both');
        $this->spend(['reference_no' => 'FT1', 'same_reference' => 1])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_a_bill_carries_vat_and_both_taxes_leave_when_it_is_paid_in_parts(): void
    {
        $this->rules(['vat_registered' => 1, 'vat_agent' => 1]);
        $this->bill(['vat' => 180000, 'vat_claimed' => 1, 'withholding' => 'services', 'vat_kept' => 'services', 'tin' => '111'])->assertSessionHasNoErrors();
        $bill = SupplierBill::sole();
        $this->assertEqualsWithDelta(1000000, $this->balance('6200'), 0.01);
        $this->assertEqualsWithDelta(180000, $this->balance('1970'), 0.01);
        $this->assertSame('111', Vendor::where('name', 'Kilimo Audit')->sole()->tin);

        $this->post(route('accounting.bills.pay', $bill), ['amount' => 590000, 'paid_on' => '2027-03-12', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        // Half of the price is 500,000: 5% is 25,000 and 6% is 30,000.
        $this->assertEqualsWithDelta(-535000, $this->balance('1100'), 0.01);
        $this->assertEqualsWithDelta(-25000, $this->balance('2520'), 0.01);
        $this->assertEqualsWithDelta(-30000, $this->balance('2530'), 0.01);
        $this->get(route('accounting.bills.show', $bill))->assertOk()->assertSee('535,000');

        $this->post(route('accounting.bills.payment.reverse', $bill->payments()->sole()), ['reason' => 'Wrong bill'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $bill->refresh()->paid);
        $this->assertEqualsWithDelta(0, $this->balance('1100'), 0.01);
        $this->get(route('accounting.bills'))->assertOk();
        $this->post(route('accounting.bills.reverse', $bill), ['reason' => 'Never came'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0, $this->balance('6200'), 0.01);
    }

    public function test_the_tax_in_fees_leaves_income_when_the_month_ends_and_only_once(): void
    {
        $this->rules(['fee_tax' => 'vat', 'fee_rate' => 18, 'fee_from' => '2027-01', 'fee_codes' => ['4200']]);
        $entry = JournalEntry::create(['entry_date' => '2027-02-10', 'description' => 'Fees', 'status' => 'Posted', 'institution_id' => $this->institution->id, 'created_by' => $this->accountant->id]);
        $entry->lines()->createMany([['coa_id' => $this->id('1100'), 'debit' => 118000, 'credit' => 0], ['coa_id' => $this->id('4200'), 'debit' => 0, 'credit' => 118000]]);
        $this->rules(['fee_tax' => 'vat', 'fee_rate' => 18, 'fee_from' => '2027-01', 'fee_codes' => ['4200'], 'vat_registered' => 1]);
        $this->bill(['bill_date' => '2027-02-05', 'amount' => 59000, 'vat' => 9000, 'vat_claimed' => 1]);

        $this->routine();
        $this->routine();

        $this->assertEqualsWithDelta(-100000, $this->balance('4200'), 0.01);
        $this->assertEqualsWithDelta(-18000, $this->balance('2550'), 0.01);
        $row = app(TaxDesk::class)->months($this->institution->id, 'vat')->firstWhere('month', '2027-02');
        $this->assertEqualsWithDelta(9000, $row['owed'], 0.01);
        $this->assertSame('2027-03-20', $row['due']->toDateString());

        $this->post(route('accounting.taxes.pay'), ['tax' => 'vat', 'month' => '2027-02', 'payment_method' => 'Bank', 'paid_on' => '2027-03-15'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0, $this->balance('2550') + $this->balance('1970'), 0.01);
        $this->assertSame(0.0, app(TaxDesk::class)->months($this->institution->id, 'vat')->sum('owed'));
    }

    public function test_income_tax_follows_the_books_until_somebody_changes_a_figure(): void
    {
        $this->travelTo('2028-04-10 09:00:00');
        $entry = JournalEntry::create(['entry_date' => '2027-06-10', 'description' => 'Interest', 'status' => 'Posted', 'institution_id' => $this->institution->id, 'created_by' => $this->accountant->id]);
        $entry->lines()->createMany([['coa_id' => $this->id('1100'), 'debit' => 10000000, 'credit' => 0], ['coa_id' => $this->id('4000'), 'debit' => 0, 'credit' => 10000000]]);
        $url = route('accounting.income_tax', ['year' => 2027]);
        $this->get($url)->assertOk()->assertSee('TZS 3,000,000');

        $this->post(route('accounting.income_tax.save', 2027), ['estimate' => 2000000])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('500,000');
        $this->post(route('accounting.income_tax.save', 2027), ['adjustments' => [['label' => 'Fines', 'amount' => 1000000], 99 => ['label' => '']], 'allowance' => 0])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('TZS 3,300,000')->assertSee('Take the figures from the books again');

        $this->post(route('accounting.income_tax.pay', 2027), ['period' => '2027-Q1', 'amount' => 500000, 'payment_method' => 'Bank', 'paid_on' => '2028-04-01'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(500000, (float) TaxPayment::sole()->amount, 0.01);
        $this->assertEqualsWithDelta(0, JournalEntryLine::whereIn('journal_id', JournalEntry::where('reference_type', 'tax_payment')->select('id'))->selectRaw('sum(debit - credit) as gap')->value('gap'), 0.01);
        $this->assertSame(2, JournalEntryLine::whereIn('journal_id', JournalEntry::where('reference_type', 'tax_payment')->select('id'))->count());
        $this->post(route('accounting.income_tax.charge', 2027))->assertSessionHasNoErrors();
        $this->post(route('accounting.income_tax.charge', 2027))->assertSessionHasErrors('general');
        $this->assertEqualsWithDelta(3300000, $this->balance('6400'), 0.01);
        $this->get($url)->assertSee('TZS 3,300,000')->assertSee('The books agree');

        $this->post(route('accounting.income_tax.save', 2027), ['from_books' => 1, 'adjustments' => [99 => ['label' => '']]])->assertSessionHasNoErrors();
        $this->get($url)->assertSee('300,000 is too much');
    }

    public function test_a_yearly_payment_is_a_cost_of_each_month_and_taking_it_back_clears_all(): void
    {
        $this->spend(['description' => 'Insurance', 'amount' => 1200000, 'expense_date' => '2027-01-05', 'spread_months' => 12])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(200000, $this->balance('6100'), 0.01);
        $this->assertEqualsWithDelta(1000000, $this->balance('1900'), 0.01);
        $this->get(route('accounting.prepaid'))->assertOk()->assertSee('Insurance');

        $this->travelTo('2027-04-02 02:00:00');
        $this->routine();
        $this->assertEqualsWithDelta(300000, $this->balance('6100'), 0.01);
        $this->post(route('accounting.prepaid.release'), ['month' => '2027-04'])->assertSessionHas('success');
        $this->post(route('accounting.prepaid.release'), ['month' => '2027-04'])->assertSessionHas('error');
        $this->assertEqualsWithDelta(800000, PrepaidCost::sole()->left(), 0.01);
        $this->get(route('accounting.expenses.show', Expense::sole()))->assertOk()->assertSee('800,000');

        $this->post(route('accounting.expenses.reverse', Expense::sole()), ['reason' => 'Cancelled'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(0, abs($this->balance('6100')) + abs($this->balance('1900')) + abs($this->balance('1100')), 0.01);
    }

    public function test_a_bill_repeats_each_month_and_a_journal_waits_as_a_draft(): void
    {
        $this->post(route('accounting.repeating.store'), ['name' => 'Rent', 'supplier' => 'Mama Neema', 'coa_id' => $this->id('6100'), 'amount' => 500000, 'every_months' => 1, 'starts_on' => '2027-01-31', 'due_days' => 5, 'withholding' => 'rent'])->assertSessionHasNoErrors();
        $this->assertSame(['2027-01-31', '2027-02-28'], SupplierBill::orderBy('bill_date')->get()->map(fn ($bill) => $bill->bill_date->toDateString())->all());
        $this->routine();
        $this->assertDatabaseCount('supplier_bills', 2);

        $journal = JournalEntry::create(['entry_date' => '2027-03-01', 'description' => 'Adjust', 'status' => 'Draft', 'institution_id' => $this->institution->id, 'created_by' => $this->accountant->id]);
        $journal->lines()->createMany([['coa_id' => $this->id('6200'), 'debit' => 5000, 'credit' => 0], ['coa_id' => $this->id('3000'), 'debit' => 0, 'credit' => 5000]]);
        $this->get(route('accounting.journals.show', $journal))->assertOk()->assertSee('Repeat this journal');
        $this->post(route('accounting.journals.repeat', $journal), ['name' => 'Adjust', 'every_months' => 3, 'starts_on' => '2027-04-01'])->assertSessionHasNoErrors();
        $this->travelTo('2027-04-01 02:00:00');
        $this->routine();
        $this->assertDatabaseHas('journal_entries', ['description' => 'Adjust, April 2027', 'status' => 'Draft']);
        $this->assertDatabaseCount('supplier_bills', 3);
        $this->get(route('accounting.repeating'))->assertOk()->assertSee('Every 3 months');

        $this->post(route('accounting.repeating.toggle', RecurringEntry::where('kind', 'bill')->sole()));
        $this->travelTo('2027-06-01 02:00:00');
        $this->routine();
        $this->assertDatabaseCount('supplier_bills', 3);
    }

    public function test_an_asset_sold_takes_its_months_first_and_one_registered_by_mistake_leaves_nothing(): void
    {
        $asset = fn (string $name): array => ['name' => $name, 'category' => 'Motor vehicles', 'cost' => 1200000, 'residual_value' => 0, 'life_months' => 12, 'purchased_on' => '2026-12-31', 'payment_method' => 'Bank'];
        $this->post(route('accounting.assets.store'), $asset('Motorbike'))->assertSessionHasNoErrors();
        $sold = FixedAsset::sole();
        $this->post(route('accounting.assets.dispose', $sold), ['disposed_on' => '2027-03-10', 'disposal_proceeds' => 1000000, 'disposal_method' => 'Bank', 'disposal_note' => 'Sold'])->assertSessionHasNoErrors();
        $months = $sold->depreciations()->count();
        $this->assertGreaterThan(1, $months);
        $this->assertEqualsWithDelta(0, $this->balance('1730') + $this->balance('1830'), 0.01);
        $this->assertEqualsWithDelta(100000 * $months, $this->balance('5600'), 0.01);

        $before = $this->balance('1100');
        $this->post(route('accounting.assets.store'), $asset('Wrong one'));
        $wrong = FixedAsset::where('name', 'Wrong one')->sole();
        $this->routine();
        $this->post(route('accounting.assets.cancel', $wrong), ['reason' => 'Never bought'])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta($before, $this->balance('1100'), 0.01);
        $this->assertEqualsWithDelta(0, abs($this->balance('1730')) + abs($this->balance('1830')), 0.01);
        $this->get(route('accounting.assets', ['status' => 'Cancelled']))->assertOk()->assertSee('Wrong one');
    }

    public function test_a_branch_has_its_own_budget_by_month_and_a_cost_above_it_can_be_refused(): void
    {
        $branch = Branch::create(['institution_id' => $this->institution->id, 'name' => 'Arusha', 'code' => 'ARU', 'is_active' => true]);
        $months = [100000, 100000, 100000, 900000, ...array_fill(0, 8, 0)];
        $this->post(route('accounting.budget.months', $this->id('6100')), ['year' => 2027, 'branch' => $branch->id, 'months' => $months])->assertSessionHasNoErrors();
        $this->get(route('accounting.budget', ['year' => 2027, 'branch' => $branch->id]))->assertOk()->assertSee('By month')->assertSee('248,387');

        $this->spend(['amount' => 400000, 'branch_id' => $branch->id])->assertSessionHas('success', fn (string $text) => str_contains($text, 'above its budget'));
        $this->post(route('accounting.budget.rule'), ['stop' => 1]);
        $this->spend(['amount' => 10000, 'branch_id' => $branch->id])->assertSessionHasErrors('general');
        $this->spend(['amount' => 10000])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('expenses', 2);
    }

    public function test_receipts_are_kept_on_the_expense_and_the_supplier_has_a_page(): void
    {
        Storage::fake('local');
        $this->bill();
        $supplier = Vendor::where('name', 'Kilimo Audit')->sole();
        $this->spend(['payee' => 'Kilimo Audit', 'receipt_no' => 'EFD-77']);
        $expense = Expense::sole();
        $this->post(route('documents.store', ['kind' => 'expense', 'id' => $expense->id]), ['type' => Document::COST_TYPES[0], 'file' => UploadedFile::fake()->create('slip.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $this->assertSame(1, $expense->documents()->count());
        $this->get(route('accounting.expenses.show', $expense))->assertOk()->assertSee('EFD-77');

        $this->put(route('accounting.suppliers.update', $supplier), ['name' => 'Kilimo Audit', 'tin' => '555', 'withholding' => 'services', 'payout_method' => 'Cash', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->get(route('accounting.suppliers.show', $supplier))->assertOk()->assertSee('INV-1')->assertSee('Office rent')->assertSee('TIN 555');
        $this->get(route('accounting.suppliers'))->assertOk()->assertSee('1,180,000');
        $this->post(route('accounting.suppliers.store'), ['name' => 'Kilimo Audit', 'payout_method' => 'Cash'])->assertSessionHasErrors('name');
    }

    public function test_petty_cash_is_filled_back_to_its_limit(): void
    {
        $this->post(route('accounting.money.open'), ['name' => 'Petty box', 'kind' => 'Cash'])->assertSessionHasNoErrors();
        $box = BankAccount::where('name', 'Petty box')->sole();
        $this->post(route('accounting.money.petty', $box), ['float_limit' => 200000])->assertSessionHasErrors('keeper_id');
        $this->post(route('accounting.money.petty', $box), ['float_limit' => 200000, 'keeper_id' => $this->accountant->id])->assertSessionHasNoErrors();
        $fill = ['from_coa_id' => $this->id('1100'), 'moved_on' => '2027-03-15'];
        $this->post(route('accounting.money.fill', $box), $fill)->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(200000, app(MoneyAccounts::class)->balance($box->coa_id), 0.01);
        $this->post(route('accounting.money.fill', $box), $fill)->assertSessionHasErrors('general');
        $this->get(route('accounting.money.accounts'))->assertOk()->assertSee('Petty box');
    }

    public function test_another_institution_sees_none_of_it(): void
    {
        $this->spend(['withholding' => 'rent']);
        $this->bill();
        [$expense, $bill, $row, $supplier] = [Expense::sole(), SupplierBill::sole(), WithheldTax::sole(), Vendor::where('name', 'Kilimo Audit')->sole()];
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        foreach ([route('accounting.expenses.show', $expense), route('accounting.bills.show', $bill), route('accounting.withheld.certificate', $row), route('accounting.suppliers.show', $supplier)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->get(route('accounting.withheld'))->assertOk()->assertDontSee('Mama Neema');
    }

    private function routine(): void
    {
        $this->artisan('books:routine')->assertSuccessful();
        Tenant::clear();
        $this->actingAs($this->accountant);
    }
}
