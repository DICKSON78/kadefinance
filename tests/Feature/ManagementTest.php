<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\Client;
use App\Models\ClientMove;
use App\Models\Coa;
use App\Models\CollectionCase;
use App\Models\DunningRule;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\JournalRule;
use App\Models\Loan;
use App\Models\NotificationLog;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\TillSession;
use App\Models\User;
use App\Services\CashAhead;
use App\Services\CollectionCases;
use App\Services\JournalPoster;
use App\Services\RepaymentService;
use App\Services\SavingsService;
use App\Services\Till;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Moves between branches and officers, cases of late loans, cash between branches, journal rules, and money ahead. */
class ManagementTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Branch $town;

    private Branch $lake;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        [$this->town, $this->lake] = [$this->branch('Town'), $this->branch('Lake')];
        $this->actingAs($this->director);
    }

    private function branch(string $name): Branch
    {
        return Branch::create(['name' => $name, 'code' => strtoupper($name), 'institution_id' => $this->institution->id, 'is_active' => true]);
    }

    private function staffAt(string $role, Branch $branch, bool $only = false): User
    {
        $user = $this->createStaff($this->institution, $role);
        $user->forceFill(['branch_id' => $branch->id, 'branch_only' => $only])->save();

        return $user;
    }

    /** Debit less credit of an account in the books of one branch. */
    private function inBranch(string $code, Branch $branch): float
    {
        return round((float) JournalEntryLine::whereHas('coa', fn ($coa) => $coa->where('code', $code))->whereHas('journal', fn ($journal) => $journal->where('branch_id', $branch->id)->where('status', 'Posted'))->get()->sum(fn ($line) => $line->debit - $line->credit), 2);
    }

    /** A client of Town with a running loan of 300,000 and savings of 50,000, all in the books. */
    private function clientOfTown(): Client
    {
        $loan = $this->createDisbursedLoan($this->institution, ['branch_id' => $this->town->id]);
        $loan->client->update(['branch_id' => $this->town->id]);
        app(JournalPoster::class)->post(app(JournalPoster::class)->disbursement($loan));
        $product = SavingsProduct::create(['name' => 'Akiba', 'code' => 'AKB', 'type' => 'savings', 'interest_rate' => 0, 'interest_posting_frequency' => 'monthly', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $account = SavingsAccount::create(['product_id' => $product->id, 'account_no' => 'ACC-1', 'client_id' => $loan->client_id, 'balance' => 0, 'status' => 'Active', 'opened_at' => now(), 'institution_id' => $this->institution->id, 'branch_id' => $this->town->id, 'created_by' => $this->director->id]);
        app(SavingsService::class)->deposit($account, 50000, 'Cash', null, $this->director->id);

        return $loan->client;
    }

    public function test_director_moves_a_client_with_loans_savings_and_books(): void
    {
        $client = $this->clientOfTown();
        $officer = $this->staffAt('Loan Officer', $this->lake);

        $this->post(route('clients.moves.store'), ['client_no' => $client->client_no, 'to_branch_id' => $this->lake->id, 'to_officer_id' => $officer->id])->assertSessionHasNoErrors();

        $loan = Loan::sole();
        $this->assertSame([$this->lake->id, $this->lake->id, $officer->id, $this->lake->id], [$client->fresh()->branch_id, $loan->branch_id, $loan->loan_officer_id, SavingsAccount::sole()->branch_id]);
        $this->assertSame([0.0, 300000.0, 0.0, -50000.0], [$this->inBranch('1500', $this->town), $this->inBranch('1500', $this->lake), $this->inBranch('2000', $this->town), $this->inBranch('2000', $this->lake)]);
        // Cash stays where it was, and what the branches owe each other cancels out.
        $this->assertSame([-250000.0, 0.0], [$this->inBranch('1000', $this->town), $this->inBranch('1000', $this->lake)]);
        $this->assertSame([250000.0, -250000.0], [$this->inBranch('1990', $this->town), $this->inBranch('1990', $this->lake)]);

        // Going back home leaves nothing behind.
        $this->post(route('clients.moves.store'), ['client_no' => $client->client_no, 'to_branch_id' => $this->town->id])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0, 300000.0], [$this->inBranch('1990', $this->town), $this->inBranch('1500', $this->lake), $this->inBranch('1500', $this->town)]);
        $this->assertSame($officer->id, $loan->fresh()->loan_officer_id);
    }

    public function test_the_other_branch_answers_a_move(): void
    {
        $client = $this->clientOfTown();
        $asker = $this->staffAt('Loan Officer', $this->town, only: true);
        $taker = $this->staffAt('Loan Officer', $this->lake, only: true);

        $this->actingAs($asker)->post(route('clients.moves.store'), ['client_no' => $client->client_no, 'to_branch_id' => $this->lake->id])->assertSessionHasNoErrors();
        $move = ClientMove::sole();
        $this->assertSame([ClientMove::WAITING, $this->town->id], [$move->status, $client->fresh()->branch_id]);
        $this->post(route('clients.moves.store'), ['client_no' => $client->client_no, 'to_branch_id' => $this->lake->id])->assertSessionHasErrors('general');
        $this->post(route('clients.moves.accept', $move))->assertForbidden();
        $this->get(route('clients.moves'))->assertOk()->assertSee('Take back')->assertDontSee('Accept</button>', false);

        $this->actingAs($taker)->get(route('clients.moves'))->assertOk()->assertSee($client->full_name)->assertSee('Accept</button>', false);
        $this->post(route('clients.moves.accept', $move))->assertSessionHasNoErrors();
        $this->assertSame($this->lake->id, Client::withoutGlobalScopes()->find($client->id)->branch_id);
        $this->post(route('clients.moves.accept', $move))->assertSessionHasErrors('general');
        // The old branch no longer sees the client.
        $this->actingAs($asker)->get(route('clients.show', $client))->assertNotFound();
    }

    public function test_a_refused_move_changes_nothing(): void
    {
        $client = $this->clientOfTown();
        $this->actingAs($this->staffAt('Loan Officer', $this->town))->post(route('clients.moves.store'), ['client_no' => $client->client_no, 'to_branch_id' => $this->lake->id]);

        $this->actingAs($this->staffAt('Loan Officer', $this->lake))->post(route('clients.moves.refuse', ClientMove::sole()), ['note' => 'Too far'])->assertSessionHasNoErrors();

        $this->assertSame(['Refused', $this->town->id, 0], [ClientMove::sole()->status, $client->fresh()->branch_id, JournalEntry::where('reference_type', 'client_move')->count()]);
    }

    public function test_loans_go_to_another_officer_and_the_change_is_kept(): void
    {
        [$old, $new] = [$this->createStaff($this->institution, 'Loan Officer'), $this->createStaff($this->institution, 'Loan Officer')];
        $loan = $this->createDisbursedLoan($this->institution, ['loan_officer_id' => $old->id]);
        $paid = $this->createLoan($this->institution, ['status' => 'Paid', 'loan_officer_id' => $old->id, 'product_id' => $loan->product_id]);

        $this->get(route('clients.moves', ['from' => $old->id]))->assertOk()->assertSee($loan->loan_no)->assertDontSee($paid->loan_no);
        $this->post(route('clients.moves.loans'), ['to_id' => $new->id, 'loans' => [$loan->id, $paid->id], 'reason' => 'Left the job'])->assertSessionHasNoErrors();

        $this->assertSame([$new->id, $old->id], [$loan->fresh()->loan_officer_id, $paid->fresh()->loan_officer_id]);
        $this->assertSame([$old->id, $new->id], [$loan->officerChanges()->sole()->from_id, $loan->officerChanges()->sole()->to_id]);
        $this->post(route('clients.moves.loans'), ['to_id' => $this->createStaff($this->institution, 'Cashier')->id, 'loans' => [$loan->id]])->assertSessionHasErrors('to_id');
        $this->actingAs($new)->post(route('clients.moves.loans'), ['to_id' => $old->id, 'loans' => [$loan->id]])->assertForbidden();
    }

    public function test_another_institution_is_out_of_reach(): void
    {
        $client = $this->clientOfTown();
        $loan = Loan::sole();
        $case = app(CollectionCases::class)->look($loan, today()->addDays(10));
        $transfer = $this->send();
        Tenant::clear();
        $other = $this->createInstitution('OTH');
        $stranger = $this->createStaff($other, 'Director');

        $this->actingAs($stranger)->post(route('clients.moves.store'), ['client_no' => $client->client_no, 'to_branch_id' => $this->lake->id])->assertSessionHasErrors();
        $this->get(route('loans.cases.show', $case))->assertNotFound();
        $this->post(route('accounting.branch_cash.receive', $transfer), ['payment_method' => 'Cash'])->assertNotFound();
        $this->get(route('reports.cash_ahead', ['branch' => $this->town->id]))->assertSessionHasErrors('branch');
        $this->assertSame(0.0, app(CashAhead::class)->look($other->id)['start']);
    }

    public function test_a_case_opens_when_a_loan_is_late_and_closes_when_it_is_paid(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $loan = $this->createDisbursedLoan($this->institution, ['loan_officer_id' => $officer->id]);

        $this->travelTo('2026-07-11 01:00:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $case = CollectionCase::sole();
        $this->assertSame(['Open', 10, 130000.0, $officer->id], [$case->status, $case->days_late, $case->amount_late, $case->assigned_to]);

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertSame(1, CollectionCase::count());

        app(RepaymentService::class)->record($loan->fresh(), 130000, now(), 'Cash', null, $this->director->id);
        $this->travelTo('2026-07-12 01:00:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertSame(['Resolved', '2026-07-12', 0], [$case->fresh()->status, $case->fresh()->closed_on->toDateString(), $case->fresh()->days_late]);
        $this->get(route('loans.cases.show', $case))->assertOk()->assertSee('Paid up');
    }

    public function test_a_broken_promise_brings_the_case_back(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->travelTo('2026-07-05 10:00:00');
        $this->post(route('loans.follow_ups.store', $loan), ['strategy' => 'Call', 'outcome' => 'Promised to pay', 'last_action_note' => 'Pays on Friday', 'promise_date' => '2026-07-08', 'promise_amount' => 130000])->assertSessionHasNoErrors();
        $case = CollectionCase::sole();
        $this->assertSame(['Promised', '2026-07-09'], [$case->status, $case->next_action_on->toDateString()]);

        $this->travelTo('2026-07-09 01:00:00');
        $this->artisan('portfolio:maintenance');
        $this->assertSame('Broken', $case->fresh()->status);
        $this->assertSame(1, $case->events()->where('event', 'Broken')->count());
        $this->get(route('loans.late', ['show' => 'due']))->assertOk()->assertSee($loan->loan_no)->assertSee('Promise broken');
    }

    public function test_a_closed_case_opens_again_only_when_the_loan_gets_worse(): void
    {
        $loan = $this->createDisbursedLoan($this->institution, ['classification' => 'Current']);
        $cases = app(CollectionCases::class);
        $this->travelTo('2026-07-11');
        $case = $cases->look($loan, today());
        $this->post(route('loans.cases.close', $case), ['reason' => 'With the lawyer'])->assertSessionHasNoErrors();

        $this->travelTo('2026-07-20');
        $this->assertNull($cases->look($loan->fresh(), today()));
        $loan->update(['classification' => 'Substandard']);
        $this->assertSame('Open', $cases->look($loan->fresh(), today())->status);
    }

    public function test_reminders_follow_their_rule_and_stop_in_hardship(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->post(route('loans.dunning.store'), ['name' => 'All', 'from_days' => 1, 'to_days' => 90, 'every_days' => 7, 'channel' => 'sms', 'message' => 'Hi {nam}'])->assertSessionHasErrors('message');
        $this->post(route('loans.dunning.store'), ['name' => 'All', 'from_days' => 1, 'to_days' => 90, 'every_days' => 30, 'channel' => 'sms', 'message' => 'All'])->assertSessionHasNoErrors();
        $this->post(route('loans.dunning.store'), ['name' => 'First', 'from_days' => 1, 'to_days' => 30, 'every_days' => 7, 'channel' => 'sms', 'message' => '{name}, {amount_late} of {loan_no} is {days_late} days late.'])->assertSessionHasNoErrors();

        $this->travelTo('2026-07-04 01:00:00');
        $this->artisan('portfolio:maintenance');
        $this->travelTo('2026-07-04 09:00:00');
        $this->artisan('collections:remind')->assertSuccessful();
        $this->artisan('collections:remind');
        $message = NotificationLog::where('related_type', CollectionCase::class)->sole();
        $this->assertSame("Bob, TZS 130,000 of {$loan->loan_no} is 3 days late.", $message->content);

        $this->travelTo('2026-07-11 09:00:00');
        $this->artisan('collections:remind');
        $this->assertSame(2, NotificationLog::where('related_type', CollectionCase::class)->count());

        $case = CollectionCase::sole();
        $this->post(route('loans.cases.hardship', $case), ['reason' => 'Lost the shop'])->assertSessionHasNoErrors();
        $this->travelTo('2026-07-20 09:00:00');
        $this->artisan('collections:remind');
        $this->assertSame(2, NotificationLog::where('related_type', CollectionCase::class)->count());
    }

    public function test_someone_who_paid_this_morning_gets_no_reminder(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        DunningRule::create(['institution_id' => $this->institution->id, 'name' => 'All', 'from_days' => 1, 'to_days' => 90, 'every_days' => 1, 'channel' => 'sms', 'message' => 'Pay', 'is_active' => true]);
        $this->travelTo('2026-07-04 01:00:00');
        $this->artisan('portfolio:maintenance');
        app(RepaymentService::class)->record($loan->fresh(), 130000, now(), 'Cash', null, $this->director->id);

        $this->artisan('collections:remind');

        $this->assertSame(0, NotificationLog::where('related_type', CollectionCase::class)->count());
        $this->assertSame('Resolved', CollectionCase::sole()->status);
    }

    private function send(float $amount = 100000): BranchTransfer
    {
        $this->post(route('accounting.branch_cash.store'), ['from_branch_id' => $this->town->id, 'to_branch_id' => $this->lake->id, 'amount' => $amount, 'payment_method' => 'Cash', 'sent_on' => today()->toDateString()])->assertSessionHasNoErrors();

        return BranchTransfer::latest('id')->first();
    }

    public function test_cash_between_branches_needs_two_people_and_leaves_nothing_between(): void
    {
        $transfer = $this->send();
        $this->assertSame([-100000.0, 100000.0], [$this->inBranch('1000', $this->town), $this->inBranch('1990', $this->town)]);
        $this->post(route('accounting.branch_cash.receive', $transfer), ['payment_method' => 'Bank'])->assertSessionHasErrors('general');

        $this->actingAs($this->staffAt('Cashier', $this->town))->post(route('accounting.branch_cash.receive', $transfer), ['payment_method' => 'Bank'])->assertForbidden();
        $this->actingAs($this->staffAt('Cashier', $this->lake))->post(route('accounting.branch_cash.receive', $transfer), ['payment_method' => 'Bank'])->assertSessionHasNoErrors();

        $this->assertSame([100000.0, -100000.0], [$this->inBranch('1100', $this->lake), $this->inBranch('1990', $this->lake)]);
        $this->assertSame('Received', $transfer->fresh()->status);
        $this->post(route('accounting.branch_cash.receive', $transfer), ['payment_method' => 'Bank'])->assertSessionHasErrors('general');
    }

    public function test_cash_that_never_left_goes_back_into_the_till(): void
    {
        $cashier = $this->staffAt('Cashier', $this->town);
        $this->actingAs($cashier)->post(route('accounting.till.open'), ['opening_amount' => 500000]);
        $transfer = $this->send();
        $till = TillSession::sole();
        $this->assertSame(400000.0, app(Till::class)->expected($till));

        $this->actingAs($this->director)->post(route('accounting.branch_cash.back', $transfer))->assertSessionHasNoErrors();
        $this->assertSame(500000.0, app(Till::class)->expected($till));
        $this->assertSame([0.0, 0.0], [$this->inBranch('1000', $this->town), $this->inBranch('1990', $this->town)]);
    }

    public function test_cash_between_the_safe_and_an_open_till_changes_the_till_and_not_the_books(): void
    {
        $cashier = $this->staffAt('Cashier', $this->town);
        $this->actingAs($cashier)->post(route('accounting.till.open'), ['opening_amount' => 100000]);
        $till = TillSession::sole();

        $this->post(route('accounting.till.move', $till), ['way' => 'in', 'amount' => 50000])->assertSessionHasNoErrors();
        $this->post(route('accounting.till.move', $till), ['way' => 'out', 'amount' => 200000])->assertSessionHasErrors('general');
        $this->post(route('accounting.till.move', $till), ['way' => 'out', 'amount' => 20000])->assertSessionHasNoErrors();

        $this->assertSame([130000.0, 0], [app(Till::class)->expected($till), JournalEntry::count()]);
        $this->get(route('accounting.till.show', $till))->assertOk()->assertSee('Between the safe and the drawer');
    }

    public function test_a_journal_rule_writes_a_draft_with_its_accounts(): void
    {
        $id = fn (string $code): int => Coa::where('code', $code)->value('id');
        $this->post(route('accounting.rules.store'), ['name' => 'Rent', 'debit_accounts' => [$id('5300')], 'credit_accounts' => [$id('1000'), $id('1100')]])->assertSessionHasNoErrors();
        $rule = JournalRule::sole();

        $this->post(route('accounting.rules.write', $rule), ['entry_date' => '2026-07-01', 'amount' => 800000, 'debit_id' => $id('5300'), 'credit_id' => $id('1400')])->assertSessionHasErrors('credit_id');
        $this->post(route('accounting.rules.write', $rule), ['entry_date' => '2026-07-01', 'amount' => 800000, 'debit_id' => $id('5300'), 'credit_id' => $id('1100'), 'branch_id' => $this->lake->id])->assertSessionHasNoErrors();

        $journal = JournalEntry::sole();
        $this->assertSame(['Draft', $this->lake->id, 800000.0, 800000.0], [$journal->status, $journal->branch_id, (float) $journal->lines->sum('debit'), (float) $journal->lines->sum('credit')]);
        $this->post(route('accounting.journals.post', $journal))->assertSessionHasNoErrors();
        $this->assertSame(800000.0, $this->inBranch('5300', $this->lake));

        $this->get(route('accounting.totals', ['from' => '2026-07-01', 'to' => '2026-07-01']))->assertOk()->assertSee('800,000.00')->assertSee('Lake');
        $csv = $this->get(route('accounting.totals', ['from' => '2026-07-01', 'to' => '2026-07-01', 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('2026-07-01,Lake,5300,"Office Rent",800000,0,1', $csv);
        $this->get(route('accounting.trial_balance', ['branch' => $this->town->id]))->assertOk()->assertDontSee('800,000.00');
    }

    public function test_money_ahead_puts_every_amount_in_its_time_and_shows_when_it_runs_short(): void
    {
        $client = $this->clientOfTown();
        $this->travelTo('2026-07-10 09:00:00');

        $ahead = app(CashAhead::class)->look($this->institution->id);

        // The first installment is late; the others come within one and within three months.
        $this->assertSame(130000.0, $ahead['late']);
        $this->assertSame([100000.0, 100000.0, 0.0], array_slice(array_values($ahead['in']['Principal of loans']), 0, 3));
        $this->assertSame(30000.0, $ahead['in']['Interest and fees of loans']['m1']);
        $this->assertSame(50000.0, $ahead['out']['Savings clients can take']['m1']);
        $this->assertSame([-250000.0, 80000.0, -170000.0, -40000.0], [$ahead['start'], $ahead['gap']['m1'], $ahead['left']['m1'], $ahead['left']['m3']]);

        $this->post(route('reports.cash_ahead.stays'), ['stays' => 60])->assertSessionHasNoErrors();
        $ahead = app(CashAhead::class)->look($this->institution->id, $this->town->id);
        $this->assertSame([20000.0, 30000.0], [$ahead['out']['Savings clients can take']['m1'], $ahead['out']['Savings clients can take']['later']]);
        $this->assertSame([], app(CashAhead::class)->look($this->institution->id, $this->lake->id)['in']);

        $this->get(route('reports.cash_ahead'))->assertOk()->assertSee('Money runs short');
        $csv = $this->get(route('reports.cash_ahead', ['export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('"Late now",100000,30000,0,0,130000', $csv);
        $this->assertStringContainsString($client->full_name, $csv);
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('reports.cash_ahead'))->assertForbidden();
    }

    public function test_every_new_page_opens(): void
    {
        foreach (['clients.moves', 'loans.dunning', 'loans.late', 'accounting.branch_cash', 'accounting.rules', 'accounting.totals', 'accounting.journals.create', 'reports.cash_ahead'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }
}
