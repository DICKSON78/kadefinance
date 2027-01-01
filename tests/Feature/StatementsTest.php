<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Support\Sheet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;
use ZipArchive;

class StatementsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Branch $town;

    private Branch $lake;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-06-30 10:00');
        $this->institution = $this->createInstitution();
        $this->town = Branch::create(['institution_id' => $this->institution->id, 'code' => 'TWN', 'name' => 'Town', 'is_active' => true]);
        $this->lake = Branch::create(['institution_id' => $this->institution->id, 'code' => 'LKE', 'name' => 'Lake', 'is_active' => true]);
        $this->actingAs($this->createStaff($this->institution, 'Accountant'));

        $this->entry('2026-03-01', '1100', '3000', 1000000, 'money_move');
        $this->entry('2026-08-01', '1100', '4000', 300000, 'loan_repayment');
        $this->entry('2027-02-01', '1100', '4000', 200000, 'loan_repayment');
        $this->entry('2027-02-10', '6000', '1100', 50000, 'expense', $this->lake);
        $this->entry('2027-03-01', '3000', '2400', 40000, 'dividend');
        $this->entry('2027-04-01', '1100', '4400', 10000, 'manual');
    }

    private function entry(string $day, string $debit, string $credit, float $amount, string $type, ?Branch $branch = null): void
    {
        $id = fn (string $code) => Coa::where('institution_id', $this->institution->id)->where('code', $code)->value('id');
        $journal = JournalEntry::create(['institution_id' => $this->institution->id, 'branch_id' => ($branch ?? $this->town)->id, 'entry_date' => $day, 'description' => $type, 'reference_type' => $type, 'status' => 'Posted', 'created_by' => auth()->id()]);
        $journal->lines()->create(['coa_id' => $id($debit), 'debit' => $amount, 'credit' => 0]);
        $journal->lines()->create(['coa_id' => $id($credit), 'debit' => 0, 'credit' => $amount]);
    }

    /** @return list<float|null> */
    private function row(Sheet $sheet, string $label, int $nth = 0): array
    {
        return collect($sheet->rows)->where('label', $label)->values()[$nth]['values'];
    }

    public function test_the_trial_balance_shows_what_was_there_before_what_moved_and_what_is_left(): void
    {
        $sheet = $this->get(route('accounting.trial_balance', ['from' => '2027-01-01', 'to' => '2027-06-30']))->assertOk()->viewData('sheet');

        $bank = collect($sheet->rows)->firstWhere('code', '1100');
        $this->assertSame([1300000.0, 0.0, 210000.0, 50000.0, 1460000.0, 0.0], $bank['values']);
        [$openDebit, $openCredit, $debit, $credit, $closeDebit, $closeCredit] = $this->row($sheet, 'Total');
        $this->assertSame([$openDebit, $debit, $closeDebit], [$openCredit, $credit, $closeCredit]);
    }

    public function test_the_profit_is_split_by_what_it_came_from_and_held_against_the_same_days_last_year(): void
    {
        $sheet = $this->get(route('accounting.income_statement'))->assertOk()->viewData('sheet');

        $this->assertSame([150000.0, 0.0], $this->row($sheet, 'Operating profit'));
        $this->assertSame([160000.0, 0.0], $this->row($sheet, 'Profit of the period'));
        $this->assertSame('01 Jan 2026 to 30 Jun 2026', $sheet->columns[1]);

        // An accountant may place an account elsewhere.
        $account = Coa::where('code', '4400')->sole();
        $this->put(route('accounting.coa.update', $account), ['name' => $account->name, 'is_active' => 1, 'section' => 'Operating'])->assertSessionHasNoErrors();
        $this->assertSame([160000.0, 0.0], $this->row($this->get(route('accounting.income_statement'))->viewData('sheet'), 'Operating profit'));
    }

    public function test_one_branch_shows_only_its_own_figures(): void
    {
        $lake = ['branch' => $this->lake->id];
        $this->get(route('accounting.income_statement', $lake))->assertOk()->assertViewHas('totalIncome', fn ($amount) => $amount == 0)->assertViewHas('totalExpenses', fn ($amount) => $amount == 50000);
        $sheet = $this->get(route('accounting.balance_sheet', $lake))->assertOk()->viewData('now');
        $this->assertEquals([-50000, 0, -50000], [$sheet['Asset'], $sheet['Liability'], $sheet['Equity']]);
        $this->assertEquals(-50000, $this->get(route('accounting.cash_flow', $lake))->assertOk()->viewData('closing'));
    }

    public function test_changes_in_equity_end_where_the_balance_sheet_ends(): void
    {
        $page = $this->get(route('accounting.equity'))->assertOk();
        $this->assertEquals([1300000, 160000, 1420000], [$page->viewData('opening'), $page->viewData('profit'), $page->viewData('closing')]);
        $this->assertSame(-40000.0, last($this->row($page->viewData('sheet'), 'Dividends')));
        $this->assertSame(1000000.0, last($this->row($page->viewData('sheet'), 'Capital, shares and grants')));
        $this->assertEquals(1420000, $this->get(route('accounting.balance_sheet'))->viewData('now')['Equity']);
    }

    public function test_every_statement_comes_as_a_pdf_and_as_an_excel_file(): void
    {
        foreach (['trial_balance', 'income_statement', 'balance_sheet', 'cash_flow', 'equity'] as $page) {
            $this->get(route('accounting.'.$page, ['as' => 'pdf']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $file = $this->get(route('accounting.'.$page, ['as' => 'xlsx']))->assertOk()->baseResponse->getFile();
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($file->getPathname()));
            $this->assertNotFalse(simplexml_load_string($zip->getFromName('xl/worksheets/sheet1.xml')));
            $zip->close();
        }
    }
}
