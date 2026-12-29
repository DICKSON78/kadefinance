<?php

namespace Tests\Feature;

use App\Exceptions\ClosedPeriodException;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\YearClosing;
use App\Services\YearEnd;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class YearEndTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    /** Income above zero, an expense below. */
    private function book(string $date, float $amount, string $status = 'Posted'): JournalEntry
    {
        $entry = JournalEntry::create(['journal_no' => uniqid(), 'entry_date' => $date, 'description' => 'x', 'status' => $status, 'institution_id' => $this->institution->id]);
        $id = fn (string $code): int => Coa::where('code', $code)->where('institution_id', $this->institution->id)->value('id');
        $entry->lines()->createMany($amount > 0
            ? [['coa_id' => $id('1100'), 'debit' => $amount, 'credit' => 0], ['coa_id' => $id('4000'), 'debit' => 0, 'credit' => $amount]]
            : [['coa_id' => $id('5300'), 'debit' => -$amount, 'credit' => 0], ['coa_id' => $id('1100'), 'debit' => 0, 'credit' => -$amount]]);

        return $entry;
    }

    private function close(int $year, float $reserve = 0): TestResponse
    {
        return $this->post(route('accounting.years.close'), ['year' => $year, 'reserve' => $reserve]);
    }

    public function test_the_profit_becomes_kept_earnings_and_reports_still_show_the_year(): void
    {
        $this->book('2026-03-01', 1000000);
        $this->book('2026-06-01', -400000);
        $this->book('2027-01-10', 50000);

        $this->close(2026, 10)->assertSessionHasNoErrors();

        $this->assertJournal(['4000' => 1000000, '5300' => -400000, '3100' => -540000, '3200' => -60000], 'year_close');
        $this->assertSame('2026-12-31', JournalEntry::where('reference_type', 'year_close')->sole()->entry_date->toDateString());
        $year = $this->get(route('accounting.income_statement', ['period' => 'custom', 'from' => '2026-01-01', 'to' => '2026-12-31']))->assertOk();
        $this->assertSame([1000000.0, 400000.0], [(float) $year->viewData('totalIncome'), (float) $year->viewData('totalExpenses')]);
        $sheet = $this->get(route('accounting.balance_sheet', ['to' => '2027-01-31']))->assertOk()->viewData('now');
        $this->assertSame([50000.0, 50000.0, 650000.0, 650000.0], [(float) $sheet['earnings'], (float) $sheet['thisYear'], (float) $sheet['Asset'], (float) $sheet['Equity']]);
    }

    public function test_nothing_enters_a_closed_year_until_it_is_opened_again(): void
    {
        $this->book('2026-03-01', 1000000);
        $this->close(2026)->assertSessionHasNoErrors();
        try {
            $this->book('2026-05-01', 5000);
            $this->fail('A closed year took a journal.');
        } catch (ClosedPeriodException) {
        }
        $this->close(2026)->assertSessionHasErrors('general');

        $this->post(route('accounting.years.reopen', YearClosing::sole()), ['reason' => 'An invoice was missing'])->assertSessionHasNoErrors();
        $this->assertJournal(['4000' => -1000000, '3100' => 1000000], 'year_close_reversal');
        $this->book('2026-05-01', 5000);
        $this->close(2026)->assertSessionHasNoErrors();
        $this->assertSame(1005000.0, YearClosing::whereNull('reopened_at')->sole()->profit);
        $this->assertSame(1005000.0, app(YearEnd::class)->profit($this->institution->id, 2026));
    }

    public function test_a_loss_and_the_years_before_go_along(): void
    {
        $this->book('2025-03-01', 100000);
        $this->book('2026-03-01', -300000);

        $this->close(2026, 10)->assertSessionHasNoErrors();

        $this->assertJournal(['4000' => 100000, '5300' => -300000, '3100' => 200000], 'year_close');
        $this->get(route('accounting.periods'))->assertOk()->assertSee('Closed with 2026');
        $this->close(2025)->assertSessionHasErrors('general');
    }

    public function test_a_running_year_or_one_with_drafts_is_not_closed(): void
    {
        $this->book('2027-01-01', 1000);
        $this->close(2027)->assertSessionHasErrors('general');
        $this->close(2026)->assertSessionHasErrors('general');
        $this->book('2026-03-01', 1000);
        $this->book('2026-04-01', 1000, 'Draft');
        $this->close(2026)->assertSessionHasErrors('general');
        $this->assertSame(0, YearClosing::count());
    }

    public function test_others_cannot_close_or_reopen(): void
    {
        $this->book('2026-03-01', 1000);
        $this->close(2026);
        $closing = YearClosing::sole();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('accounting.years.close'), ['year' => 2026])->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->post(route('accounting.years.reopen', $closing), ['reason' => 'x'])->assertNotFound();
    }
}
