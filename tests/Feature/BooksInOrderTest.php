<?php

namespace Tests\Feature;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\BankReconciliation;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\JournalEntry;
use App\Models\ProvisioningRule;
use App\Models\User;
use App\Services\JournalPoster;
use App\Services\MoneyAccounts;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** The books stay true: every figure counts once, on its own day, and what people write themselves is seen by a second pair of eyes. */
class BooksInOrderTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $accountant;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-15 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->accountant = $this->createStaff($this->institution, 'Accountant'));
    }

    private function id(string $code): int
    {
        return Coa::where('code', $code)->where('institution_id', $this->institution->id)->value('id');
    }

    private function balance(string $code, ?string $on = null): float
    {
        return app(MoneyAccounts::class)->balances([$this->id($code)], $on)[$this->id($code)] ?? 0.0;
    }

    private function write(string $debit, string $credit, float $amount, string $day = '2027-03-10'): TestResponse
    {
        return $this->post(route('accounting.journals.store'), ['entry_date' => $day, 'description' => 'By hand', 'lines' => [
            ['coa_id' => $this->id($debit), 'debit' => $amount], ['coa_id' => $this->id($credit), 'credit' => $amount],
        ]]);
    }

    private function posted(string $debit, string $credit, float $amount, string $day = '2027-03-10'): JournalEntry
    {
        $this->write($debit, $credit, $amount, $day)->assertSessionHasNoErrors();
        $journal = JournalEntry::latest('id')->first();
        $this->actingAs($this->director)->post(route('accounting.journals.post', $journal))->assertSessionHasNoErrors();
        $this->actingAs($this->accountant);

        return $journal->refresh();
    }

    public function test_provisions_of_an_earlier_day_do_not_change_the_later_ones(): void
    {
        foreach ([[0, 30, 1], [31, 60, 50], [61, 3650, 100]] as [$from, $to, $percent]) {
            ProvisioningRule::create(['name' => "{$from}", 'min_par_days' => $from, 'max_par_days' => $to, 'provision_percentage' => $percent, 'is_active' => true, 'institution_id' => $this->institution->id]);
        }
        $this->travelTo('2027-01-01 09:00:00');
        $this->createDisbursedLoan($this->institution);
        $this->travelTo('2027-03-15 09:00:00');
        $this->post(route('accounting.provisions.post'), ['as_of_date' => '2027-03-15'])->assertSessionHasNoErrors();
        $this->post(route('accounting.provisions.post'), ['as_of_date' => '2027-02-15'])->assertSessionHasNoErrors();

        $this->assertSame([-150000.0, -300000.0], [$this->balance('1510', '2027-02-15'), $this->balance('1510')]);
        $journal = JournalEntry::where('reference_type', 'provision')->first();
        $this->post(route('accounting.journals.void', $journal), ['reason' => 'x'])->assertSessionHasErrors('general');
    }

    public function test_a_loss_uses_the_allowance_first_and_the_rest_is_a_cost(): void
    {
        $loan = $this->createDisbursedLoan($this->institution, ['write_off_reason' => 'Gone']);
        $journals = app(JournalPoster::class);
        $journals->post($journals->provision($this->institution->id, null, 100000, '2027-03-01', 'x', null));
        $journals->post($journals->writeOff($loan, 300000, null));

        $this->assertJournal(['1510' => 100000, '5500' => 200000, '1500' => -300000], 'loan_write_off');
        $this->assertSame(0.0, $this->balance('1510'));
    }

    public function test_the_writer_of_a_journal_does_not_post_it_when_somebody_else_can(): void
    {
        $this->write('5300', '1100', 5000)->assertSessionHasNoErrors();
        $journal = JournalEntry::sole();
        $this->assertSame('JE-2027-'.str_pad((string) $journal->id, 5, '0', STR_PAD_LEFT), $journal->journal_no);

        $this->post(route('accounting.journals.post', $journal))->assertSessionHasErrors('general');
        $this->assertSame('Draft', $journal->refresh()->status);

        $this->director->update(['is_active' => false]);
        $this->post(route('accounting.journals.post', $journal))->assertSessionHasNoErrors();
        $this->assertSame('Posted', $journal->refresh()->status);
        $this->assertSame(['CREATE', 'POST'], AuditLog::where('entity_type', 'JournalEntry')->orderBy('id')->pluck('action')->all());
    }

    public function test_accounts_that_follow_their_own_records_take_nothing_by_hand(): void
    {
        $this->write('5300', '1500', 5000)->assertSessionHasErrors('general');
        $this->post(route('accounting.expenses.store'), ['coa_id' => $this->id('2000'), 'amount' => 700, 'description' => 'x', 'expense_date' => '2027-03-01', 'payment_method' => 'Cash'])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertFalse($this->get(route('accounting.journals.create'))->viewData('coas')->contains('id', $this->id('2000')));

        $this->put(route('accounting.coa.update', $this->id('1500')), ['name' => 'Loans', 'is_active' => 1, 'by_hand' => 1])->assertSessionHasNoErrors();
        $this->write('5300', '1500', 5000)->assertSessionHasNoErrors();
    }

    public function test_an_account_switched_off_takes_nothing_and_the_ones_of_the_system_stay_on(): void
    {
        $this->put(route('accounting.coa.update', $this->id('1500')), ['name' => 'Loans', 'is_active' => 0])->assertSessionHasErrors('general');
        // Rewards for clients who bring others are written there.
        $this->put(route('accounting.coa.update', $this->id('5700')), ['name' => 'Marketing', 'is_active' => 0])->assertSessionHasErrors('general');
        $this->put(route('accounting.coa.update', $this->id('5800')), ['name' => 'Professional Fees', 'is_active' => 0])->assertSessionHasNoErrors();
        $this->write('5800', '1100', 500)->assertSessionHasErrors('general');
        $this->assertNull(Coa::find($this->id('5800'))->by_hand);
    }

    public function test_voiding_checks_the_money_and_keeps_who_did_it(): void
    {
        InstitutionSetting::setValue($this->institution->id, MoneyAccounts::SETTING, '1');
        $in = $this->posted('1100', '4600', 9000);
        $out = $this->posted('5300', '1100', 8000);

        $this->post(route('accounting.journals.void', $in), ['reason' => 'Twice'])->assertSessionHasErrors('general');
        $this->post(route('accounting.journals.void', $out), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->post(route('accounting.journals.void', $in), ['reason' => 'Twice'])->assertSessionHasNoErrors();
        $this->assertSame(['Voided', $this->accountant->id, 'Twice', 'By hand'], [$in->refresh()->status, $in->voided_by, $in->void_reason, $in->description]);
        $this->assertSame(0.0, $this->balance('1100'));
    }

    public function test_what_the_bank_agreed_with_is_not_voided(): void
    {
        $journal = $this->posted('1100', '4600', 5000, '2027-03-01');
        $line = $journal->lines()->where('coa_id', $this->id('1100'))->value('id');
        $this->post(route('accounting.reconciliation.store'), ['coa_id' => $this->id('1100'), 'started_at' => '2027-03-01', 'ended_at' => '2027-03-05', 'closing_balance' => 5000, 'cleared' => [$line]]);
        $this->assertTrue(BankReconciliation::sole()->reconciled);

        $this->post(route('accounting.journals.void', $journal), ['reason' => 'x'])->assertSessionHasErrors('general');
        $this->assertSame('Posted', $journal->refresh()->status);
    }

    public function test_a_period_closes_only_when_it_is_over_and_nothing_waits_in_it(): void
    {
        $period = fn (string $name, string $from, string $to) => $this->post(route('accounting.periods.store'), ['name' => $name, 'start_date' => $from, 'end_date' => $to]);
        $period('February', '2027-02-01', '2027-02-28')->assertSessionHasNoErrors();
        $period('Again', '2027-02-15', '2027-03-31')->assertSessionHasErrors('general');
        $period('March', '2027-03-01', '2027-03-31')->assertSessionHasNoErrors();
        [$february, $march] = AccountingPeriod::orderBy('start_date')->get()->all();

        $this->write('5300', '1100', 5000, '2027-02-10');
        $this->get(route('accounting.periods'))->assertOk()->assertSee('No journal waits as a draft');
        $this->post(route('accounting.periods.close', $february))->assertSessionHasErrors('general');
        JournalEntry::sole()->delete();
        $this->post(route('accounting.periods.close', $february))->assertSessionHasNoErrors();
        $this->post(route('accounting.periods.close', $march))->assertSessionHasErrors('general');
        $this->post(route('accounting.periods.open', $february))->assertSessionHasErrors('reason');
        $this->post(route('accounting.periods.open', $february), ['reason' => 'A bill came late'])->assertSessionHasNoErrors();
        $this->assertSame(['CREATE', 'CREATE', 'CLOSE', 'REOPEN'], AuditLog::where('entity_type', 'AccountingPeriod')->orderBy('id')->pluck('action')->all());
    }

    protected function tearDown(): void
    {
        Tenant::clear();
        parent::tearDown();
    }
}
