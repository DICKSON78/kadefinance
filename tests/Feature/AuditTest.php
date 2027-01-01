<?php

namespace Tests\Feature;

use App\Models\AuditFinding;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\User;
use App\Services\AuditChecks;
use App\Services\AuditSamples;
use App\Services\AuditSeals;
use App\Services\RepaymentService;
use App\Support\Abilities;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AuditTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-10 10:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->auditor = $this->createStaff($this->institution, 'Auditor');
        $this->actingAs($this->director);
    }

    /** Paid out through the page, with a journal. */
    private function lent(array $attributes = [], array $place = []): Loan
    {
        $loan = $this->createLoan($this->institution, ['product_id' => $this->createLoanProduct($this->institution, ['code' => uniqid()])->id, 'status' => 'Approved', ...$attributes]);
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', ...$this->toBank(), ...$place])->assertSessionHasNoErrors();

        return $loan->fresh();
    }

    private function found(string $check): array
    {
        return Tenant::runAs($this->institution->id, fn () => app(AuditChecks::class)->run($check, $this->institution->id, new ReportPeriod(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31')))->pluck('what')->all());
    }

    public function test_an_auditor_opens_pages_and_changes_nothing_but_findings(): void
    {
        $loan = $this->lent();
        $this->actingAs($this->auditor);

        foreach (['home', 'audit.index', 'audit.sample', 'audit.findings', 'audit.seals', 'admin.audit', 'admin.logs', 'accounting.money', 'accounting.reconciliation.index', 'accounting.journals', 'accounting.till', 'loans.index', 'loans.money_sent', 'clients.index', 'savings.index', 'payroll.index', 'compliance.index'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('loans.show', $loan))->assertOk();
        $this->get(route('users.index'))->assertForbidden();

        $before = JournalEntry::count();
        $this->post(route('accounting.journals.store'), ['entry_date' => '2026-07-10'])->assertSessionHasErrors('general');
        $this->post(route('loans.money_sent.settle', $loan->sendings()->sole()), ['arrived' => 1])->assertSessionHasErrors('general');
        $this->postJson(route('accounting.money.in'), [])->assertForbidden();
        $this->assertSame([$before, 'Sent'], [JournalEntry::count(), $loan->sendings()->sole()->status]);
    }

    public function test_every_way_to_change_something_is_closed_to_an_auditor(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class)->actingAs($this->auditor);
        $open = [];
        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            if (array_intersect(['POST', 'PUT', 'PATCH', 'DELETE'], $route->methods()) === [] || ! in_array('auth', $route->gatherMiddleware(), true) || str_starts_with($name, 'audit.') || str_starts_with($name, 'users.') || str_starts_with($name, 'support.') || in_array($name, ['logout', 'alerts.read', 'files.locks.close'], true)) { // The last hides again what a code opened for the auditor alone.
                continue;
            }
            $answer = $this->call($route->methods()[0], '/'.preg_replace('/\{[^}]+\}/', '1', $route->uri()), [], [], [], ['HTTP_ACCEPT' => 'application/json']);
            if (! in_array($answer->status(), [403, 404], true)) {
                $open[$name] = $answer->status();
            }
        }
        $this->assertSame([], $open);
    }

    public function test_a_director_can_make_an_auditor_and_only_directors_and_auditors_open_the_desk(): void
    {
        $this->assertSame([], array_diff(Abilities::of($this->auditor), Abilities::of($this->director)));
        $this->assertNotContains('loans.approve', Abilities::of($this->auditor));
        $this->get(route('audit.index'))->assertOk();
        foreach (['Loan Officer', 'Cashier', 'Accountant'] as $role) {
            $this->actingAs($this->createStaff($this->institution, $role))->get(route('audit.index'))->assertForbidden();
        }
    }

    public function test_every_check_opens_and_a_clean_book_raises_nothing_about_the_books(): void
    {
        $this->lent();
        foreach (array_keys(AuditChecks::forKind(false)) as $check) {
            $this->get(route('audit.check', $check))->assertOk();
            $this->get(route('audit.check', [$check, 'export' => 'csv']))->assertOk();
        }
        foreach (['unbalanced', 'loan_ledger', 'savings_ledger', 'no_journal', 'closed_period', 'backdated', 'odd_hours', 'manual', 'sent_elsewhere', 'shared_account', 'twice'] as $check) {
            $this->assertSame([], $this->found($check), $check);
        }
        $this->get(route('audit.check', 'nothing'))->assertNotFound();
    }

    public function test_an_insurer_has_its_own_checks(): void
    {
        Tenant::clear();
        $this->actingAs($this->createInsuranceStaff($this->createInsurer()))->get(route('audit.index'))->assertOk()->assertDontSee('One account, many borrowers')->assertSee('Journals that do not balance');
        $this->get(route('audit.check', 'papers'))->assertNotFound();
        $this->get(route('audit.sample'))->assertOk();
        $this->get(route('audit.report'))->assertOk();
    }

    public function test_figures_changed_in_the_database_are_found(): void
    {
        $loan = $this->lent();
        DB::table('journal_entry_lines')->where('loan_id', $loan->id)->where('debit', '>', 0)->update(['debit' => 350000]);

        $this->assertCount(1, $this->found('unbalanced'));
        $this->assertSame([$loan->loan_no], $this->found('loan_ledger'));

        $other = $this->createDisbursedLoan($this->institution, ['product_id' => $loan->product_id]);
        $this->assertSame([$other->loan_no], $this->found('no_journal'));
    }

    public function test_people_and_places_that_do_not_fit_are_found(): void
    {
        $alone = $this->lent(['created_by' => $this->director->id, 'approved_by' => $this->director->id]);
        $this->assertSame([$alone->loan_no], $this->found('one_person'));

        $second = $this->lent(['payout_method' => 'Bank', 'payout_provider' => 'nmb', 'payout_account' => '555666'], ['payout_account' => $alone->sendings()->sole()->account_no, 'payout_note' => 'His brother']);
        $this->assertSame([$second->loan_no], $this->found('sent_elsewhere'));
        $this->assertCount(1, $this->found('shared_account'));
        $this->assertCount(1, $this->found('twins'), 'Both clients have one phone');

        $this->director->update(['phone' => '+255712345678']);
        $this->assertEqualsCanonicalizing([$alone->loan_no, $second->loan_no], $this->found('staff'));
        $this->assertSame([], $this->found('not_confirmed') ? [] : ['none'], 'The dates run past three days after the payouts');
    }

    public function test_doubled_and_reversed_payments_and_late_entries_are_found(): void
    {
        $loan = $this->lent();
        $first = app(RepaymentService::class)->record($loan, 10000, '2026-07-10', 'Cash');
        $second = app(RepaymentService::class)->record($loan->fresh(), 10000, '2026-07-10', 'Cash');
        $this->assertSame([$second->payment_no], $this->found('twice'));

        $this->post(route('loans.repayments.reverse', $second), ['reason' => 'Written twice'])->assertSessionHasNoErrors();
        $this->assertSame([[], [$second->payment_no]], [$this->found('twice'), $this->found('reversed')]);

        $this->travelTo('2026-07-20 23:30');
        $this->post(route('loans.repay', $loan), ['amount' => 5000, 'payment_date' => '2026-07-12', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->found('backdated'));
        $this->assertCount(1, $this->found('odd_hours'));
        $this->assertNotNull($first);
    }

    public function test_an_account_that_was_ever_below_zero_is_found_even_when_it_was_filled_later(): void
    {
        $this->lent();
        $this->travelTo('2026-07-15 10:00');
        $this->get(route('accounting.money.accounts'));
        $bank = Coa::where('code', '1100')->sole();
        $this->post(route('accounting.money.in'), ['to_coa_id' => $bank->id, 'source' => 'owners', 'amount' => 900000, 'moved_on' => '2026-07-15'])->assertSessionHasNoErrors();

        $this->assertSame([$bank->name], $this->found('below_zero'));
        $this->assertSame([$bank->name], $this->found('not_reconciled'));
    }

    public function test_the_same_draw_number_picks_the_same_records(): void
    {
        foreach (range(1, 12) as $number) {
            $this->createDisbursedLoan($this->institution, ['product_id' => Loan::first()?->product_id ?? $this->createLoanProduct($this->institution)->id, 'disbursed_amount' => $number * 1000]);
        }
        $period = new ReportPeriod(CarbonImmutable::parse('2026-01-01'), CarbonImmutable::parse('2026-12-31'));
        $pick = fn (int $seed) => app(AuditSamples::class)->pick('payouts', $period, 6, $seed);

        $this->assertSame($pick(7)['rows']->pluck('what')->all(), $pick(7)['rows']->pluck('what')->all());
        $this->assertSame([12000.0, 11000.0], $pick(7)['rows']->where('why', 'Largest')->pluck('amount')->all());
        $this->assertCount(6, $pick(7)['rows']->pluck('what')->unique());
        $this->assertNotSame($pick(7)['rows']->pluck('what')->all(), $pick(8)['rows']->pluck('what')->all());
        $this->assertStringContainsString('Papers to see', $this->get(route('audit.sample', ['kind' => 'payouts', 'seed' => 7, 'export' => 'csv']))->streamedContent());
        foreach (array_keys(AuditSamples::KINDS) as $kind) {
            $this->get(route('audit.sample', ['kind' => $kind]))->assertOk();
        }
    }

    public function test_a_finding_is_answered_by_management_and_closed_by_the_auditor(): void
    {
        $this->actingAs($this->auditor)->post(route('audit.findings.raise'), ['title' => 'Papers missing', 'detail' => 'LN-1 has no agreement', 'risk' => 'High', 'amount' => 300000, 'answer_by' => '2026-07-20'])->assertSessionHasNoErrors();
        $finding = AuditFinding::sole();
        $this->assertSame('AF-0001', $finding->finding_no);
        $this->post(route('audit.findings.answer', $finding), ['answer' => 'Fine'])->assertSessionHasErrors('general');
        $this->post(route('audit.findings.close', $finding), ['note' => 'Fine'])->assertSessionHasErrors('general');

        $this->actingAs($this->director)->post(route('audit.findings.answer', $finding), ['answer' => 'It was scanned today'])->assertSessionHasNoErrors();
        $this->post(route('audit.findings.close', $finding), ['note' => 'Fine'])->assertSessionHasErrors('general');
        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('audit.findings.close', $finding), ['note' => 'Fine'])->assertSessionHasErrors('general');

        $this->actingAs($this->auditor)->post(route('audit.findings.reopen', $finding), ['note' => 'Page two is missing'])->assertSessionHasNoErrors();
        $this->assertSame('Open', $finding->fresh()->status);
        $this->actingAs($this->director)->post(route('audit.findings.answer', $finding), ['answer' => 'Page two added'])->assertSessionHasNoErrors();
        $this->actingAs($this->auditor)->post(route('audit.findings.close', $finding), ['note' => 'Seen'])->assertSessionHasNoErrors();
        $this->assertSame('Closed', $finding->fresh()->status);
        $this->get(route('audit.findings'))->assertOk()->assertSee('Page two added');
        $this->assertStringStartsWith('%PDF', $this->get(route('audit.report'))->assertOk()->getContent());

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Auditor'))->post(route('audit.findings.close', $finding), ['note' => 'x'])->assertNotFound();
        $this->get(route('audit.findings'))->assertDontSee('Papers missing');
    }

    private function seals(): array
    {
        return Tenant::runAs($this->institution->id, function (): array {
            app(AuditSeals::class)->seal($this->institution->id);

            return app(AuditSeals::class)->verify($this->institution->id);
        });
    }

    public function test_a_sealed_record_that_is_changed_or_removed_breaks_the_chain(): void
    {
        $loan = $this->lent();
        $this->assertSame(0, $this->seals()['kinds']['journals']['records'], 'What was just written waits five minutes');
        $this->travel(10)->minutes();
        $look = $this->seals();
        $this->assertTrue($look['whole']);
        $this->assertSame(1, $look['kinds']['journals']['records']);
        $code = $look['kinds']['journals']['code'];

        // More work comes after the seal, and a payout that is undone is new journals, not changed ones.
        app(RepaymentService::class)->record($loan, 10000, '2026-07-10', 'Cash');
        $this->travel(10)->minutes();
        $this->assertTrue($this->seals()['whole']);
        $this->get(route('audit.seals', ['code' => substr($code, 0, 20)]))->assertOk()->assertSee('Nothing before it was changed');
        $this->get(route('audit.seals', ['code' => str_repeat('a', 20)]))->assertSee('not in the chain');

        $line = DB::table('journal_entry_lines')->orderBy('id')->first();
        DB::table('journal_entry_lines')->where('id', $line->id)->update(['debit' => 1]);
        $this->assertFalse($this->seals()['kinds']['journals']['whole']);
        DB::table('journal_entry_lines')->where('id', $line->id)->update(['debit' => $line->debit]);
        $this->assertTrue($this->seals()['whole']);

        DB::table('audit_logs')->where('institution_id', $this->institution->id)->orderBy('id')->limit(1)->delete();
        $look = $this->seals();
        $this->assertSame([true, false], [$look['kinds']['journals']['whole'], $look['kinds']['trail']['whole']]);
        $this->post(route('audit.seals.look'))->assertSessionHas('error');
    }

    public function test_a_draft_posted_after_its_seal_and_a_void_do_not_break_the_chain(): void
    {
        $journal = JournalEntry::create(['journal_no' => 'JE-D', 'entry_date' => '2026-07-10', 'description' => 'Draft', 'status' => 'Draft', 'institution_id' => $this->institution->id, 'created_by' => $this->director->id]);
        $this->lent();
        $this->travel(10)->minutes();
        $this->assertSame(1, $this->seals()['kinds']['journals']['records']);

        $journal->update(['status' => 'Posted', 'description' => 'Ready']);
        $this->lent();
        $this->travel(10)->minutes();
        $look = $this->seals();
        $this->assertSame([true, 3], [$look['whole'], $look['kinds']['journals']['records']]);

        $journal->update(['status' => 'Voided']);
        $this->assertTrue($this->seals()['whole']);
        DB::table('journal_entries')->where('id', $journal->id)->update(['description' => 'Something else']);
        $this->assertFalse($this->seals()['whole']);
    }

    public function test_the_audit_trail_cannot_be_changed_by_the_system(): void
    {
        $this->lent();
        $this->expectException(\LogicException::class);

        AuditLog::first()->update(['summary' => 'Nothing happened']);
    }

    public function test_journals_of_nobody_and_of_days_to_come_are_found(): void
    {
        $this->lent();
        $this->assertSame([], $this->found('stray'));
        $this->assertSame([], $this->found('ahead'));

        $entry = JournalEntry::where('status', 'Posted')->firstOrFail();
        DB::table('journal_entries')->where('id', $entry->id)->update(['entry_date' => '2026-08-01']);
        $this->assertCount(1, $this->found('ahead'));

        DB::table('journal_entries')->where('id', $entry->id)->update(['institution_id' => null]);
        $this->assertCount(1, $this->found('stray'));
    }
}
