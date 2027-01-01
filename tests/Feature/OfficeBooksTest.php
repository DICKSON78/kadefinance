<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Complaint;
use App\Models\Institution;
use App\Models\InstitutionType;
use App\Models\Loan;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SupplierBill;
use App\Services\LoanBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class OfficeBooksTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01 10:00');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function account(string $code): Coa
    {
        return Coa::where('code', $code)->sole();
    }

    /** @param  array<string, mixed>  $attributes */
    private function bill(array $attributes = []): TestResponse
    {
        return $this->post(route('accounting.bills.store'), [
            'supplier' => 'Kariakoo Printers', 'bill_no' => 'B-1', 'description' => 'Passbooks', 'coa_id' => $this->account('5900')->id,
            'amount' => 300000, 'bill_date' => '2026-05-10', 'due_date' => '2026-06-10', ...$attributes,
        ]);
    }

    private function file(string $type, string $csv, string $asOf = '2026-06-30'): TestResponse
    {
        return $this->post(route('admin.import.store'), ['type' => $type, 'as_of' => $asOf, 'file' => UploadedFile::fake()->createWithContent('data.csv', $csv)]);
    }

    public function test_a_bill_is_a_cost_when_it_arrives_and_a_debt_until_paid(): void
    {
        $this->bill()->assertSessionHasNoErrors();
        $bill = SupplierBill::sole();
        $this->assertJournal(['5900' => 300000, '2310' => -300000], 'supplier_bill', $bill->id);
        $this->bill()->assertSessionHasErrors('bill_no');
        $this->get(route('accounting.bills', ['show' => 'late']))->assertOk()->assertSee('21 days late');

        $pay = fn (float $amount) => $this->post(route('accounting.bills.pay', $bill), ['amount' => $amount, 'paid_on' => '2026-07-01', 'payment_method' => 'Bank']);
        $pay(100000)->assertSessionHasNoErrors();
        $this->assertJournal(['2310' => 100000, '1100' => -100000], 'supplier_payment');
        $pay(200001)->assertSessionHasErrors('general');
        $this->post(route('accounting.bills.reverse', $bill), ['reason' => 'Mistake'])->assertStatus(409);
        $pay(200000)->assertSessionHasNoErrors();
        $this->assertSame(0.0, $bill->refresh()->left());
    }

    public function test_an_unpaid_bill_can_be_reversed_and_recorded_again(): void
    {
        $this->bill();
        $this->post(route('accounting.bills.reverse', SupplierBill::sole()), ['reason' => 'Wrong amount'])->assertSessionHasNoErrors();
        $this->assertJournal(['5900' => -300000, '2310' => 300000], 'supplier_bill_reversal');
        $this->bill(['amount' => 250000])->assertSessionHasNoErrors();
        $this->assertSame(250000.0, SupplierBill::unpaid()->sole()->left());
    }

    public function test_the_budget_is_compared_with_the_books_to_date(): void
    {
        $supplies = $this->account('5900');
        $this->bill();
        $this->post(route('accounting.budget.store'), ['year' => 2026, 'amounts' => [$supplies->id => 365000, $this->account('4000')->id => '']])->assertSessionHasNoErrors();

        // 1 July is day 182 of 365.
        $rows = $this->get(route('accounting.budget', ['year' => 2026]))->assertOk()->viewData('rows');
        $row = $rows['Expense']->first(fn ($row) => $row['account']->id === $supplies->id);
        $this->assertSame([182000.0, 300000.0, -118000.0], [$row['to_date'], $row['actual'], $row['better']]);

        $this->post(route('accounting.budget.store'), ['year' => 2026, 'amounts' => [$supplies->id => '']]);
        $this->assertSame(0, Budget::count());
    }

    public function test_the_balance_sheet_keeps_the_profit_of_earlier_years_apart(): void
    {
        $this->bill(['bill_date' => '2025-12-20', 'due_date' => '2026-01-20']);
        $this->bill(['bill_no' => 'B-2', 'amount' => 50000]);

        $now = $this->get(route('accounting.balance_sheet'))->assertOk()->viewData('now');
        $this->assertEquals([-350000, -50000], [$now['earnings'], $now['thisYear']]);
        $this->assertEquals($now['Asset'], $now['Liability'] + $now['Equity']);
    }

    public function test_clients_loans_and_savings_are_brought_over(): void
    {
        $this->createLoanProduct($this->institution, ['code' => 'BUS', 'min_duration' => 1, 'max_duration' => 12]);
        SavingsProduct::create(['name' => 'Ordinary', 'code' => 'ORD', 'type' => 'savings', 'interest_rate' => 3, 'institution_id' => $this->institution->id, 'is_active' => true]);

        $this->file('clients', "\xEF\xBB\xBFFirst Name;Last Name;Gender;Phone;Monthly Income\nAsha;Juma;Female;0712 000 001;600000\nJuma;Ali;Male;+255712000002;\n")->assertSessionHasNoErrors()->assertSessionMissing('problems');
        $this->assertSame(2, Client::count());

        // Two installments are left, the first of them 16 days late on the day of the move.
        $this->file('loans', "client,product_code,original_amount,disbursed_on,principal_left,installments_left,next_due_date,interest_left\n255712000001,bus,900000,2026-01-14,300000,2,2026-06-14,45001\n")->assertSessionMissing('problems');
        $loan = Loan::sole();
        $this->assertSame(['2026-06-14', '2026-07-14'], $loan->schedules->map(fn ($row) => $row->due_date->toDateString())->all());
        $this->assertSame([300000.0, 45001.0], [(float) $loan->schedules->sum('principal'), (float) $loan->schedules->sum('interest')]);
        $this->assertJournal(['1500' => 300000, '3900' => -300000], 'opening_loan', $loan->id);
        $this->assertSame([300000.0, 16], collect(app(LoanBook::class)->at('2026-06-30')->sole())->only('principal', 'days')->values()->all());

        $this->file('savings', "client,product_code,balance\n0712000002,ORD,150000\n")->assertSessionMissing('problems');
        $this->assertSame(150000.0, (float) SavingsAccount::sole()->balance);
        $this->assertJournal(['2000' => -150000, '3900' => 150000], 'opening_savings');

        $this->artisan('accounting:backfill-journals', ['--commit' => true]);
        $this->assertDatabaseCount('journal_entries', 2);
        $this->post(route('loans.repay', $loan), ['amount' => 100000, 'payment_method' => 'Cash', 'payment_date' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->get(route('loans.show', $loan))->assertOk();
    }

    public function test_a_file_with_one_wrong_line_saves_nothing_and_names_every_problem(): void
    {
        $this->createClient($this->institution);
        $this->file('clients', "first_name,last_name,gender,phone\nAsha,Juma,Female,0712000001\nNeema,Kato,Woman,0713000000\nAli,Omari,Male,0712345678\nZena,Ali,Female,0712000001\n");

        $problems = session('problems');
        $this->assertSame([3, 4, 5], array_keys($problems));
        $this->assertStringContainsString('already registered', $problems[4][0]);
        $this->assertStringContainsString('line 2', $problems[5][0]);
        $this->assertSame(1, Client::count());
        $this->get(route('admin.import'))->assertOk();
        $this->file('clients', "name\nAsha\n")->assertSessionHasErrors('file');
        foreach (['clients', 'loans', 'savings'] as $type) {
            $this->get(route('admin.import.template', $type))->assertOk();
        }
    }

    public function test_a_complaint_has_a_deadline_and_needs_an_answer(): void
    {
        $this->post(route('compliance.complaint_store'), ['complainant_name' => 'Asha', 'description' => 'Charged twice', 'received_at' => '2026-06-10'])->assertSessionHasNoErrors();
        $complaint = Complaint::sole();
        $this->assertTrue($complaint->isLate());

        $this->post(route('compliance.complaint_resolve', $complaint), ['status' => 'Resolved'])->assertSessionHasErrors('response');
        $this->post(route('compliance.complaint_resolve', $complaint), ['status' => 'Resolved', 'response' => 'The second charge was returned.', 'outcome' => 'Put right'])->assertSessionHasNoErrors();
        $this->assertFalse($complaint->refresh()->isOpen());
        $this->get(route('compliance.complaints'))->assertOk()->assertSee('The second charge was returned.');
    }

    public function test_an_insurance_company_gets_the_complaints_but_not_the_lending_returns(): void
    {
        $this->institution->update(['mfi_tier' => InstitutionType::INSURER]);
        $this->assertTrue($this->institution->refresh()->isInsurer());

        $this->get(route('compliance.complaints'))->assertOk()->assertSee('Agent or broker');
        $this->get(route('compliance.classification'))->assertForbidden();
        $this->get(route('admin.import'))->assertForbidden();
    }
}
