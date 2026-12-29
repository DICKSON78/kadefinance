<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\NightlyRun;
use App\Models\User;
use App\Services\InterestEarned;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Four controls taken from the design of Apache Fineract: a second person, one save for each form, interest as earned, and a night that survives a fault. */
class ControlsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-01 09:00');
        $this->institution = $this->createInstitution();
        $this->institution->update(['installed_apps' => null]);
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->accountant = $this->createStaff($this->institution, 'Accountant');
        $this->actingAs($this->director);
    }

    /** @param  array<string, float>  $from */
    private function needSecond(array $from): void
    {
        $this->actingAs($this->director)->post(route('approvals.rules'), ['on' => array_keys($from), 'from' => $from])->assertSessionHasNoErrors();
    }

    /** @return array<string, mixed> */
    private function expense(float $amount): array
    {
        return ['coa_id' => Coa::where('code', '5300')->value('id'), 'amount' => $amount, 'description' => 'Office rent', 'expense_date' => '2026-10-01', 'payment_method' => 'Bank'];
    }

    private function balance(string $code): float
    {
        return (float) JournalEntryLine::withoutGlobalScopes()->whereHas('coa', fn ($coa) => $coa->withoutGlobalScopes()->where('code', $code)->where('institution_id', $this->institution->id))
            ->get()->sum(fn ($line) => $line->debit - $line->credit);
    }

    public function test_work_above_the_limit_waits_for_a_second_person(): void
    {
        $this->needSecond(['accounting.expenses.store' => 100000]);
        $this->actingAs($this->accountant)->post(route('accounting.expenses.store'), $this->expense(99999))->assertSessionHas('success');
        $this->assertSame(1, Expense::count());

        $this->post(route('accounting.expenses.store'), $this->expense(100000))->assertSessionHas('info')->assertSessionMissing('success');
        $this->assertSame(1, Expense::count());
        $held = ApprovalRequest::sole();
        $this->post(route('accounting.expenses.store'), $this->expense(100000));
        $this->assertSame(1, ApprovalRequest::count());

        // Nobody agrees to their own work.
        $this->post(route('approvals.agree', $held))->assertSessionHasErrors('general');
        $this->assertSame('Waiting', $held->refresh()->status);

        $this->actingAs($this->director)->get(route('approvals.index'))->assertOk()->assertSee('Office rent')->assertSee('100,000');
        $this->post(route('approvals.agree', $held))->assertSessionHas('success')->assertSessionHasNoErrors();
        $expense = Expense::latest('id')->first();
        $this->assertEquals([100000, $this->accountant->id], [$expense->amount, $expense->created_by]);
        $this->assertSame(-199999.0, $this->balance('1100'));
        $this->assertSame(['Agreed', $this->director->id], [$held->refresh()->status, $held->decided_by]);
        $this->assertAuthenticatedAs($this->director);

        $this->post(route('approvals.agree', $held))->assertSessionHasErrors('general');
        $this->assertSame(2, Expense::count());
    }

    public function test_mistakes_are_shown_to_the_person_who_made_them(): void
    {
        $this->needSecond(['accounting.expenses.store' => 0]);
        $this->actingAs($this->accountant)->post(route('accounting.expenses.store'), ['description' => ''] + $this->expense(5000))->assertSessionHasErrors('description');
        $this->assertSame(0, ApprovalRequest::count());
    }

    public function test_work_that_is_no_longer_possible_keeps_waiting_and_can_be_refused(): void
    {
        $this->needSecond(['loans.writeoff' => 0]);
        $loan = $this->createDisbursedLoan($this->institution);
        $this->post(route('loans.writeoff', $loan), ['reason' => 'Lost'])->assertSessionHas('info');
        $this->assertSame('Disbursed', $loan->refresh()->status);
        $held = ApprovalRequest::sole();

        $loan->update(['status' => 'Paid']);
        $this->actingAs($this->accountant)->post(route('approvals.agree', $held))->assertSessionHasErrors('general');
        $this->assertSame('Waiting', $held->refresh()->status);

        $this->post(route('approvals.refuse', $held))->assertSessionHasErrors('note');
        $this->post(route('approvals.refuse', $held), ['note' => 'Already paid'])->assertSessionHas('success');
        $this->assertSame('Refused', $held->refresh()->status);
        $this->actingAs($this->director)->get(route('approvals.index'))->assertSee('Already paid');
    }

    public function test_a_write_off_is_done_in_the_name_of_the_maker(): void
    {
        $this->needSecond(['loans.writeoff' => 0]);
        $loan = $this->createDisbursedLoan($this->institution);
        $this->post(route('loans.writeoff', $loan), ['reason' => 'Lost']);

        $this->actingAs($this->accountant)->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasNoErrors();
        $this->assertSame(['Written_Off', $this->director->id], [$loan->refresh()->status, $loan->written_off_by]);
    }

    public function test_the_maker_needs_the_right_to_do_it_on_the_day_it_is_agreed(): void
    {
        $this->needSecond(['accounting.expenses.store' => 0]);
        $this->actingAs($this->accountant)->post(route('accounting.expenses.store'), $this->expense(5000));
        $this->accountant->update(['account_type' => 'Cashier']);
        $this->accountant->roles()->detach();

        $this->actingAs($this->director)->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasErrors('general');
        $this->assertSame(0, Expense::count());
    }

    public function test_it_is_refused_when_nobody_else_can_agree(): void
    {
        $this->needSecond(['accounting.expenses.store' => 0]);
        $this->accountant->update(['is_active' => false]);

        $this->post(route('accounting.expenses.store'), $this->expense(5000))->assertSessionHasErrors('general');
        $this->assertSame([0, 0], [Expense::count(), ApprovalRequest::count()]);
    }

    public function test_approvals_stay_within_the_institution_and_the_role(): void
    {
        $this->needSecond(['accounting.expenses.store' => 0]);
        $this->actingAs($this->accountant)->post(route('accounting.expenses.store'), $this->expense(5000));
        $held = ApprovalRequest::sole();

        $this->actingAs($this->createStaff($this->institution, 'Cashier'));
        $this->get(route('approvals.index'))->assertOk()->assertDontSee('Office rent');
        $this->post(route('approvals.agree', $held))->assertForbidden();
        $this->post(route('approvals.refuse', $held), ['note' => 'No'])->assertForbidden();
        $this->post(route('approvals.rules'))->assertForbidden();

        Tenant::clear(); // a new request starts without a tenant
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->post(route('approvals.agree', $held))->assertNotFound();
        $this->get(route('approvals.index'))->assertDontSee('Office rent');
    }

    public function test_a_form_sent_twice_is_saved_once(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $payment = ['amount' => 130000, 'payment_date' => '2026-10-01', 'payment_method' => 'Cash', '_once' => 'form-1'];

        $this->post(route('loans.repay', $loan), ['amount' => -5] + $payment)->assertSessionHasErrors();
        $this->post(route('loans.repay', $loan), $payment)->assertSessionHasNoErrors();
        $this->post(route('loans.repay', $loan), $payment)->assertSessionHas('info');
        $this->assertSame(1, LoanRepayment::count());

        $this->post(route('loans.repay', $loan), ['_once' => 'form-2'] + $payment)->assertSessionHasNoErrors();
        $this->assertSame(2, LoanRepayment::count());
    }

    /** Lent on 1 September, 30,000 interest a month. */
    private function countAsEarned(): Loan
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->post(route('accounting.interest.save'), ['way' => 'earned'])->assertSessionHasNoErrors();

        return $loan;
    }

    public function test_interest_is_income_when_it_is_earned(): void
    {
        $loan = $this->countAsEarned();
        $this->assertSame([30000.0, -30000.0], [$this->balance('1540'), $this->balance('4000')]);

        // Paying moves it from owed to received; income stays the same.
        $this->post(route('loans.repay', $loan), ['amount' => 130000, 'payment_date' => '2026-10-01', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->artisan('portfolio:maintenance', ['--as-of' => '2026-10-02'])->assertSuccessful();
        $this->assertSame([0.0, -30000.0], [$this->balance('1540'), $this->balance('4000')]);

        // Half of October, 15 of 31 days.
        $this->travelTo('2026-10-17 01:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertSame([14516.0, -44516.0], [$this->balance('1540'), $this->balance('4000')]);
    }

    public function test_interest_paid_early_is_not_income_yet(): void
    {
        $loan = $this->countAsEarned();
        $loan->schedules()->where('installment_no', 1)->update(['paid_interest' => 30000]);
        $loan->schedules()->where('installment_no', 2)->update(['paid_interest' => 30000]);
        app(InterestEarned::class)->post($this->institution->id, today()->toImmutable());

        $this->assertSame([0.0, -30000.0, 30000.0], [$this->balance('1540'), $this->balance('2450'), $this->balance('4000')]);
    }

    public function test_a_loan_that_is_too_late_stops_earning(): void
    {
        $loan = $this->countAsEarned();
        $this->travelTo('2027-01-05 01:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertTrue($loan->refresh()->is_non_accrual);
        $this->assertSame([0.0, 0.0], [$this->balance('1540'), $this->balance('4000')]);
        $this->get(route('accounting.interest'))->assertOk()->assertSee('In suspense')->assertSee('90,000');
        $this->assertStringContainsString($loan->loan_no, $this->get(route('accounting.interest', ['csv' => 1]))->streamedContent());
    }

    public function test_going_back_to_paid_takes_the_interest_out_again(): void
    {
        $this->countAsEarned();
        $this->post(route('accounting.interest.save'), ['way' => 'paid'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 0.0], [$this->balance('1540'), $this->balance('4000')]);
    }

    public function test_interest_is_not_counted_unless_it_was_chosen(): void
    {
        $this->createDisbursedLoan($this->institution);
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame(0.0, $this->balance('1540'));
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('accounting.interest.save'), ['way' => 'earned'])->assertForbidden();
    }

    public function test_one_broken_record_does_not_stop_the_night(): void
    {
        $broken = $this->createDisbursedLoan($this->institution);
        $good = $this->createDisbursedLoan($this->institution, ['product_id' => $broken->product_id]);
        Loan::updating(function (Loan $loan) use ($broken): void {
            throw_if($loan->id === $broken->id, new \RuntimeException('Broken on purpose'));
        });

        $this->travelTo('2026-10-11 01:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame(10, (int) $good->refresh()->days_overdue);
        $run = NightlyRun::where('step', 'Days late and classification')->sole();
        $this->assertSame([1, 1], [$run->done, $run->failed]);
        $this->assertStringContainsString("Loan #{$broken->id}", $run->problems);
    }

    public function test_a_sleeping_loan_wakes_when_the_client_pays(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $loan->update(['is_dormant' => true, 'dormant_date' => '2026-09-20']);
        $this->post(route('loans.repay', $loan), ['amount' => 130000, 'payment_date' => '2026-10-01', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertFalse($loan->refresh()->is_dormant);
    }
}
