<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Models\PayrollEmployee;
use App\Models\PayrollLeave;
use App\Models\User;
use App\Notifications\Alert;
use App\Services\Alerts;
use App\Services\Payroll;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AlertTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    /** @return array<string, User> One person per role. */
    private function createTeam(Institution $institution): array
    {
        return collect(['Director', 'Loan Officer', 'Cashier', 'Accountant'])
            ->mapWithKeys(fn (string $role) => [$role => $this->createStaff($institution, $role)])->all();
    }

    /** @param  array<string, User>  $team */
    private function assertTold(array $team, string $title, array $roles): void
    {
        $told = array_keys(array_filter($team, fn (User $user) => $user->notifications()->get()->contains(fn ($alert) => $alert->data['title'] === $title)));

        $this->assertEqualsCanonicalizing($roles, $told, $title);
    }

    public function test_each_step_of_a_loan_tells_who_acts_next(): void
    {
        $institution = $this->createInstitution();
        $team = $this->createTeam($institution);
        $approver = $this->createStaff($institution, 'Loan Officer');
        $other = $this->createTeam($this->createInstitution('OTH'));
        $product = $this->createLoanProduct($institution);

        $this->actingAs($team['Loan Officer'])->post(route('loans.store'), [
            'client_id' => $this->createClient($institution)->id, 'product_id' => $product->id, 'applied_amount' => 300000, 'tenor' => 3, 'payout_method' => 'Cash',
        ])->assertSessionHasNoErrors();
        $loan = $product->loans()->sole();
        $this->assertTold($team, 'New loan application', ['Director']);
        $this->assertSame(1, $approver->notifications()->count());

        $this->actingAs($approver)->post(route('loans.approve', $loan))->assertSessionHasNoErrors();
        $this->assertTold($team, 'Loan approved', ['Director', 'Cashier', 'Loan Officer']);

        $this->actingAs($team['Cashier'])->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertTold($team, 'Loan paid out', ['Loan Officer']);

        foreach ($other as $user) {
            $this->assertSame(0, $user->notifications()->count());
        }
    }

    public function test_rejection_reaches_the_person_who_prepared_the_loan(): void
    {
        $institution = $this->createInstitution();
        $team = $this->createTeam($institution);
        $loan = $this->createLoan($institution, ['created_by' => $team['Loan Officer']->id]);

        $this->actingAs($team['Director'])->post(route('loans.reject', $loan), ['notes' => 'Too much debt'])->assertSessionHasNoErrors();

        $this->assertTold($team, 'Loan rejected', ['Loan Officer']);
    }

    public function test_loan_that_falls_late_is_reported_once(): void
    {
        $institution = $this->createInstitution();
        $team = $this->createTeam($institution);
        $this->createDisbursedLoan($institution)->schedules()->first()->update(['due_date' => today()->subDay()]);

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertTold($team, 'Installments missed', ['Director', 'Loan Officer']);
        $this->assertSame(1, $team['Director']->notifications()->count());
    }

    public function test_new_institution_reaches_only_the_platform_owner(): void
    {
        $owner = $this->createStaff(null, 'Super');
        $team = $this->createTeam($this->createInstitution());

        app(Alerts::class)->institutionJoined('Newcomer');

        $this->assertSame('Newcomer has registered.', $owner->notifications()->sole()->data['body']);
        $this->assertTold($team, 'New institution', []);
    }

    public function test_feed_shows_own_alerts_and_opening_one_marks_it_read(): void
    {
        $institution = $this->createInstitution();
        [$director, $cashier] = [$this->createStaff($institution, 'Director'), $this->createStaff($institution, 'Cashier')];
        $director->notify(new Alert('Mine', 'Body', '/dashboard'));
        $cashier->notify(new Alert('Theirs', 'Body', '/dashboard'));
        $this->actingAs($director);

        $this->getJson(route('alerts.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(1, 'alerts')->assertJsonPath('alerts.0.title', 'Mine');
        $this->get(route('alerts.open', $cashier->notifications()->sole()->id))->assertNotFound();
        $this->get(route('alerts.open', $director->notifications()->sole()->id))->assertRedirect('/dashboard');

        $this->getJson(route('alerts.feed'))->assertJsonPath('unread', 0);
        $this->assertSame(1, $cashier->unreadNotifications()->count());
    }

    public function test_mark_all_read_and_the_full_list(): void
    {
        $user = $this->createStaff($this->createInstitution(), 'Cashier');
        $user->notify(new Alert('One', 'Body', '/dashboard'));
        $this->actingAs($user)->get(route('alerts.index'))->assertOk()->assertSee('Mark all as read');

        $this->postJson(route('alerts.read'))->assertOk();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_work_that_waits_stays_on_the_list_but_the_bell_counts_it_only_until_it_is_opened(): void
    {
        $institution = $this->createInstitution();
        $officer = $this->createStaff($institution, 'Loan Officer');
        $director = $this->createStaff($institution, 'Director');
        $loan = $this->createLoan($institution, ['created_by' => $officer->id]);
        $this->createLoan($this->createInstitution('OTH'));

        // Nobody was told about this one, yet it waits.
        $this->actingAs($director)->getJson(route('alerts.feed'))
            ->assertJsonPath('badge', 1)->assertJsonPath('waiting.0.title', '1 application')->assertJsonPath('unread', 1);
        $this->actingAs($officer)->getJson(route('alerts.feed'))->assertJsonPath('badge', 0);

        // An unread alert about the same loan is not counted twice.
        app(Alerts::class)->applicationSubmitted($loan);
        $this->travel(1)->second();
        $director->notify(new Alert('Other', 'Body', '/dashboard'));
        $this->actingAs($director)->getJson(route('alerts.feed'))->assertJsonPath('badge', 2);
        $this->postJson(route('alerts.read'))->assertOk();
        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 0)->assertJsonPath('waiting.0.title', '1 application');
        $this->get(route('alerts.index'))->assertSee('1 application')->assertDontSee('Nothing yet. New');

        $loan->update(['status' => 'Approved']);
        // The same loan asks for something else now.
        $this->getJson(route('alerts.feed'))->assertJsonPath('waiting.0.title', '1 approved loan')->assertJsonPath('badge', 1);
    }

    public function test_opening_the_page_by_any_road_takes_the_number_down(): void
    {
        $institution = $this->createInstitution();
        $director = $this->createStaff($institution, 'Director');
        $loans = [$first = $this->createLoan($institution), $this->another($first, 2), $this->another($first, 3)];
        app(Alerts::class)->applicationSubmitted($loans[0]);
        $director->notify(new Alert('Loan paid out', 'Body', route('loans.show', $loans[0], false)));
        $at = fn (string $page) => $this->actingAs($director)->getJson(route('alerts.feed', ['at' => $page]));

        $at('/home')->assertJsonPath('badge', 3);
        $at(route('loans.show', $loans[0], false))->assertJsonPath('badge', 2)->assertJsonPath('waiting.0.title', '3 applications');
        $this->assertSame(0, $director->unreadNotifications()->count());
        // The list shows them all.
        $at(route('loans.applications', [], false).'?q=x')->assertJsonPath('badge', 0);
        $this->another($first, 4);
        $at('/home')->assertJsonPath('badge', 1);
    }

    private function another(Loan $loan, int $number): Loan
    {
        $copy = $loan->replicate()->fill(['loan_no' => $loan->loan_no.'-'.$number]);
        $copy->save();

        return $copy;
    }

    public function test_an_alert_for_a_job_a_colleague_has_done_is_over(): void
    {
        $institution = $this->createInstitution();
        $director = $this->createStaff($institution, 'Director');
        $loan = $this->createLoan($institution);
        app(Alerts::class)->applicationSubmitted($loan);
        $this->actingAs($director)->getJson(route('alerts.feed'))->assertJsonPath('badge', 1);

        $loan->update(['status' => 'Rejected']);
        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 0);
        $this->assertSame(0, $director->unreadNotifications()->count());
    }

    public function test_salaries_and_requests_of_the_staff_wait_behind_the_bell_until_they_are_done(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($director = $this->createStaff($institution, 'Director'));
        $employee = PayrollEmployee::create(['emp_no' => 'E-1', 'first_name' => 'Neema', 'last_name' => 'Kileo', 'gender' => 'Female', 'basic_salary' => 900000, 'joining_date' => '2020-01-01', 'status' => 'Active', 'institution_id' => $institution->id]);
        $month = now()->format('Y-m');
        app(Payroll::class)->run($month);
        $leave = PayrollLeave::create(['employee_id' => $employee->id, 'leave_type' => 'Annual', 'leave_from' => today()->addMonths(2), 'leave_to' => today()->addMonths(2), 'total_days' => 1, 'status' => 'Pending', 'institution_id' => $institution->id]);
        $waits = fn (): array => array_column($this->getJson(route('alerts.feed'))->json('waiting'), 'body');

        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 2);
        $this->assertSame(['1 to approve, TZS 900,000', 'Asked by the staff'], $waits());

        $leave->update(['status' => 'Rejected']);
        $this->post(route('payroll.approve_all'), ['month' => $month])->assertSessionHasNoErrors();
        $this->assertSame(['1 to pay, TZS 900,000'], $waits());
        $this->post(route('payroll.pay_all'), ['month' => $month, 'payment_mode' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertSame([], $waits());
        $this->assertDatabaseHas('audit_logs', ['action' => 'APPROVE']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'PAY']);
    }
}
