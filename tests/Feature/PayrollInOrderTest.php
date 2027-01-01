<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\Institution;
use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\JournalEntryLine;
use App\Models\LoanRepayment;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\StaffAppraisal;
use App\Models\StaffClaim;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Models\StatutoryPayment;
use App\Models\User;
use App\Notifications\Alert;
use App\Services\Payroll;
use App\Support\AppSetup;
use App\Support\LeaveRules;
use App\Support\PayRules;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class PayrollInOrderTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        // September 2026 has 22 working days, 26 with Saturdays.
        $this->travelTo('2026-09-30 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        AppSetup::run($this->institution);
    }

    /** @param  array<string, mixed>  $attributes */
    private function employee(array $attributes = [], bool $statutory = false): PayrollEmployee
    {
        $employee = PayrollEmployee::create([
            'emp_no' => 'E-'.uniqid(), 'first_name' => 'Neema', 'last_name' => 'Kileo', 'gender' => 'Female', 'basic_salary' => 1100000, 'joining_date' => '2020-01-01', 'status' => 'Active',
            'bank_name' => 'NMB Bank', 'bank_account_no' => '2011002003', 'institution_id' => $this->institution->id, ...$attributes,
        ]);
        PayrollEmployeePayhead::where('employee_id', $employee->id)->delete();
        foreach ($statutory ? PayrollPayhead::whereIn('category', ['stat-paye', 'stat-nssf-emp', 'stat-emp-nssf', 'stat-emp-wcf'])->get() : [] as $payhead) {
            PayrollEmployeePayhead::create(['employee_id' => $employee->id, 'payhead_id' => $payhead->id, 'amount' => 0, 'effective_from' => '2020-01-01', 'is_active' => true]);
        }

        return $employee;
    }

    private function salary(PayrollEmployee $employee, string $month = '2026-09'): PayrollSalary
    {
        app(Payroll::class)->run($month);

        return PayrollSalary::where('employee_id', $employee->id)->where('payroll_month', $month)->sole();
    }

    private function approve(PayrollSalary $salary): PayrollSalary
    {
        $this->post(route('payroll.salary.approve', $salary))->assertSessionHasNoErrors();
        $this->assertSame('Approved', $salary->refresh()->status);

        return $salary;
    }

    private function owed(string $account): float
    {
        return round((float) JournalEntryLine::whereHas('coa', fn ($coa) => $coa->where('code', $account))->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as owed')->value('owed'), 2);
    }

    public function test_drafts_follow_leave_absence_holidays_and_payheads_without_being_asked(): void
    {
        $employee = $this->employee();
        $salary = $this->salary($employee);

        $this->post(route('hr.attendance.store'), ['day' => '2026-09-07', 'staff' => [$employee->id => ['status' => 'Absent']]])->assertSessionHasNoErrors();
        $this->assertEquals(1050000, $salary->refresh()->net_pay);

        $this->post(route('working_days.holidays.store'), ['name' => 'Holiday', 'starts_on' => '2026-09-07'])->assertSessionHasNoErrors();
        $this->assertEquals(1100000, $salary->refresh()->net_pay);

        PayrollLeave::create(['employee_id' => $employee->id, 'leave_type' => 'Unpaid', 'leave_from' => '2026-09-08', 'leave_to' => '2026-09-09', 'total_days' => 2, 'status' => 'Approved', 'institution_id' => $this->institution->id]);
        $this->assertEquals(1000000, $salary->refresh()->net_pay);
    }

    public function test_six_working_days_make_a_day_worth_less(): void
    {
        $employee = $this->employee(['basic_salary' => 1300000]);
        $this->post(route('hr.setup.update'), ['week' => 6, 'sector' => 'micro', 'heslb_day' => 15])->assertSessionHasNoErrors();
        $this->post(route('hr.attendance.store'), ['day' => '2026-09-05', 'staff' => [$employee->id => ['status' => 'Absent']]])->assertSessionHasNoErrors();

        $this->assertEquals(1250000, $this->salary($employee)->net_pay);
        $employee->update(['work_days' => 5]);
        app(Payroll::class)->refreshDrafts();
        // A Saturday is not a working day for somebody who works five days.
        $this->assertEquals(1300000, $this->salary($employee)->net_pay);
    }

    public function test_a_raise_leaves_older_months_alone_and_pays_what_is_owed_for_approved_ones(): void
    {
        $employee = $this->employee();
        $this->approve($this->salary($employee, '2026-08'));
        $this->post(route('hr.staff.pay', $employee), ['basic_salary' => 1200000, 'effective_from' => '2026-08-01', 'reason' => 'Promotion'])->assertSessionHasNoErrors();

        $this->assertEquals(1100000, PayrollSalary::where('payroll_month', '2026-08')->sole()->gross_pay);
        $this->assertDatabaseHas('payroll_extras', ['employee_id' => $employee->id, 'payroll_month' => '2026-09', 'kind' => 'Salary arrears', 'amount' => 100000]);
        $this->assertEquals(1300000, $this->salary($employee)->gross_pay);
        $this->assertEquals(1100000, $this->salary($employee, '2026-07')->gross_pay);

        $this->post(route('hr.staff.pay', $employee), ['basic_salary' => 900000, 'effective_from' => '2026-08-01', 'reason' => 'Mistake'])->assertSessionHasErrors('effective_from');
        $this->assertTrue(AuditLog::where('summary', 'like', '%1,100,000 to TZS 1,200,000 from 01 Aug 2026: Promotion%')->exists());
    }

    public function test_a_raise_for_later_begins_on_its_day(): void
    {
        $employee = $this->employee();
        $this->post(route('hr.staff.pay', $employee), ['basic_salary' => 1500000, 'effective_from' => '2026-10-16', 'reason' => 'Yearly raise'])->assertSessionHasNoErrors();
        $this->assertEquals(1100000, $employee->refresh()->basic_salary);
        $this->assertEquals(1100000, $this->salary($employee)->gross_pay);
        // 11 of the 22 working days of October are before the 16th.
        $this->assertEquals(1300000, $this->salary($employee, '2026-10')->gross_pay);

        $this->travelTo('2026-10-16 00:10');
        Payroll::startNewPay();
        $this->assertEquals(1500000, $employee->refresh()->basic_salary);
    }

    public function test_salary_and_account_need_a_second_person_and_the_staff_form_cannot_change_them(): void
    {
        Notification::fake();
        $hr = $this->createStaff($this->institution, 'HR Manager');
        $second = $this->createStaff($this->institution, 'Director');
        $employee = $this->employee(['user_id' => $this->createStaff($this->institution, 'Cashier')->id]);
        $maker = $hr->can('hr.manage') ? $hr : $second;

        $this->actingAs($maker)->post(route('hr.staff.place', $employee), ['pay_method' => 'Bank', 'bank_name' => 'CRDB Bank', 'bank_account_no' => '0150999888'])->assertSessionHasNoErrors();
        $this->assertSame('2011002003', $employee->refresh()->bank_account_no);
        $this->put(route('hr.staff.update', $employee), ['first_name' => 'Neema', 'last_name' => 'Kileo', 'basic_salary' => 9000000, 'bank_account_no' => '0150999888'])->assertSessionHasNoErrors();
        $this->assertEquals(1100000, $employee->refresh()->basic_salary);
        $this->assertSame('2011002003', $employee->bank_account_no);

        $this->actingAs($this->director)->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasNoErrors();
        $this->assertSame('0150999888', $employee->refresh()->bank_account_no);
        Notification::assertSentTo($employee->user, Alert::class, fn (Alert $alert) => str_contains(json_encode($alert->toArray($employee->user)), 'goes to another place'));
    }

    public function test_nobody_adds_to_or_approves_their_own_salary(): void
    {
        $accountant = $this->createStaff($this->institution, 'Accountant');
        $this->assertTrue($accountant->can('payroll.manage'));
        $own = $this->salary($this->employee(['user_id' => $accountant->id]));
        $other = PayrollSalary::where('employee_id', $this->employee()->id)->first() ?? $this->salary(PayrollEmployee::latest('id')->first());

        $this->actingAs($accountant);
        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', 'employee_id' => $own->employee_id, 'kind' => 'Bonus', 'amount' => 500000])->assertSessionHasErrors('general');
        $this->post(route('payroll.salary.approve', $own))->assertSessionHasErrors('general');
        $this->post(route('payroll.approve_all'), ['month' => '2026-09'])->assertSessionHas('success');
        $this->assertSame('Draft', $own->refresh()->status);
        $this->assertSame('Approved', $other->refresh()->status);
        $this->assertSame(0, PayrollExtra::count());
    }

    public function test_an_approved_salary_and_its_payment_can_be_taken_back(): void
    {
        $employee = $this->employee(statutory: true);
        $salary = $this->approve($this->salary($employee));
        $net = (float) $salary->net_pay;
        $this->post(route('payroll.salary.paid', $salary), ['payment_mode' => 'Bank'])->assertSessionHasNoErrors();
        $this->post(route('payroll.salary.reopen', $salary), ['reason' => 'Wrong'])->assertSessionHasErrors('general');

        $this->post(route('payroll.salary.unpay', $salary), ['reason' => 'The bank sent it back'])->assertSessionHasNoErrors();
        $this->assertSame('Approved', $salary->refresh()->status);
        $this->assertEquals(0, $this->owed('1100'));
        $this->post(route('payroll.salary.reopen', $salary), ['reason' => 'Overtime was forgotten'])->assertSessionHasNoErrors();
        $this->assertSame('Draft', $salary->refresh()->status);
        $this->assertEquals(0, $this->owed('2500'));
        $this->assertEquals(0, $this->owed('1100'));

        $this->approve($salary);
        $this->post(route('payroll.salary.paid', $salary), ['payment_mode' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertEquals($net, $this->owed('1000'));
    }

    public function test_tax_handed_over_is_reversed_and_keeps_its_salary_closed(): void
    {
        $salary = $this->approve($this->salary($this->employee(statutory: true)));
        $this->post(route('payroll.statutory.pay'), ['month' => '2026-09', 'body' => 'nssf', 'paid_on' => '2026-09-30', 'payment_method' => 'Bank', 'reference_no' => 'N-1'])->assertSessionHas('success');
        $this->assertEquals(220000, $this->owed('1100'));
        $this->post(route('payroll.salary.reopen', $salary), ['reason' => 'Wrong'])->assertSessionHasErrors('general');

        $this->post(route('payroll.statutory.reverse', StatutoryPayment::sole()), ['reason' => 'Paid twice at the bank'])->assertSessionHasNoErrors();
        $this->assertEquals(0, $this->owed('1100'));
        // The same reference may be used again once its payment is gone.
        $this->post(route('payroll.statutory.pay'), ['month' => '2026-09', 'body' => 'nssf', 'paid_on' => '2026-09-30', 'payment_method' => 'Bank', 'reference_no' => 'n-1'])->assertSessionHas('success');
        $this->get(route('payroll.statutory', ['month' => '2026-09']))->assertOk()->assertSee('Reversed')->assertSee('N-1');
    }

    public function test_files_hold_only_salaries_waiting_to_be_paid_each_to_its_own_place(): void
    {
        $bank = $this->employee(['first_name' => 'Asha']);
        $phone = $this->employee(['first_name' => 'Juma', 'pay_method' => 'Mobile_Money', 'phone_network' => array_key_first(config('money_places.networks')), 'phone_money_no' => '0754123456']);
        $none = $this->employee(['first_name' => 'Peter', 'bank_account_no' => null]);
        app(Payroll::class)->run('2026-09');
        $this->post(route('payroll.approve_all'), ['month' => '2026-09'])->assertSessionHas('success');

        $file = $this->get(route('payroll.bank_file', ['month' => '2026-09']))->assertOk()->streamedContent();
        $this->assertStringContainsString('ASHA', $file);
        $this->assertStringNotContainsString('JUMA', $file);
        $this->assertStringNotContainsString('PETER', $file);
        $this->assertStringContainsString('255754123456', $this->get(route('payroll.bank_file', ['month' => '2026-09', 'format' => 'phone']))->assertOk()->streamedContent());
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('No account or phone number: Peter Kileo');

        $this->post(route('payroll.pay_all'), ['month' => '2026-09', 'payment_mode' => 'Own'])->assertSessionHas('success', fn (string $text) => str_contains($text, '2 salaries paid') && str_contains($text, '1 not paid'));
        $this->assertSame('Mobile Money', PayrollSalary::where('employee_id', $phone->id)->sole()->payment_mode);
        $this->assertSame('Approved', PayrollSalary::where('employee_id', $none->id)->sole()->status);
        $this->get(route('payroll.bank_file', ['month' => '2026-09']))->assertSessionHasErrors('general');
        $this->assertSame('Bank', PayrollSalary::where('employee_id', $bank->id)->sole()->payment_mode);
    }

    public function test_what_is_missing_is_shown_before_approval_and_contributions_are_added(): void
    {
        $employee = $this->employee(['basic_salary' => 500000]);
        $this->salary($employee);
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('Nothing is counted for PAYE')->assertSee('below the lowest pay of TZS 699,000')->assertSee('No NSSF number');

        $this->post(route('payroll.add_statutory', $employee))->assertSessionHasNoErrors();
        $this->assertEquals(50000, PayrollSalary::sole()->breakdowns()->whereHas('payhead', fn ($payhead) => $payhead->where('category', 'stat-nssf-emp'))->sum('amount'));
        $this->post(route('payroll.process'), ['payroll_month' => '2027-01'])->assertSessionHasErrors('general');
    }

    /** @return array<string, array{array<string, mixed>, float}> */
    public static function taxes(): array
    {
        return [
            // 1,100,000 less 110,000 pension: 103,000 on 760,000 and 25% of 230,000.
            'lives here' => [[], 125500],
            'does not live here' => [['is_resident' => false], 165000],
            'second job' => [['is_secondary' => true], 297000],
        ];
    }

    /** @param  array<string, mixed>  $who */
    #[DataProvider('taxes')]
    public function test_tax_follows_where_the_person_lives_and_which_job_it_is(array $who, float $tax): void
    {
        $salary = $this->salary($this->employee($who, statutory: true));

        $this->assertEquals($tax, $salary->breakdowns()->whereHas('payhead', fn ($payhead) => $payhead->where('category', 'stat-paye'))->sum('amount'));
    }

    public function test_benefits_in_kind_are_taxed_and_never_paid_out(): void
    {
        $employee = $this->employee(statutory: true);
        $plain = $this->salary($employee);
        $before = (float) $plain->net_pay;
        $this->post(route('hr.staff.benefits.store', $employee), ['kind' => 'Car', 'first_month' => '2026-09', 'details' => ['engine' => 1800, 'made_in' => 2024]])->assertSessionHasNoErrors();
        $this->post(route('hr.staff.benefits.store', $employee), ['kind' => 'House', 'first_month' => '2026-09', 'details' => ['market_rent' => 400000, 'employer_cost' => 300000, 'rent_paid' => 100000]])->assertSessionHasNoErrors();

        $plain->refresh();
        // A car of 1,800 cc under five years old is 500,000 a year; the house is 300,000 less the rent paid.
        $this->assertEquals(round(500000 / 12 + 200000, 2), $plain->benefits);
        $this->assertEquals(1100000, $plain->gross_pay);
        $this->assertEqualsWithDelta($before - $this->extraTax(990000, 500000 / 12 + 200000), $plain->net_pay, 0.02);
        $this->approve($plain);
        $this->assertStringContainsString('Benefits in kind', $this->get(route('payroll.statutory.file', ['body' => 'tra', 'month' => '2026-09']))->assertOk()->streamedContent());
        $this->get(route('payroll.payslip', $plain))->assertOk()->assertSee('Taxed with the pay, not paid in money');
        $this->get(route('payroll.reports', 'register').'?month=2026-09')->assertOk();
    }

    private function extraTax(float $taxable, float $more): float
    {
        $tax = fn (float $amount): float => $amount > 1000000 ? 128000 + ($amount - 1000000) * 0.3 : 68000 + ($amount - 760000) * 0.25;

        return $tax($taxable + $more) - $tax($taxable);
    }

    public function test_a_loss_takes_at_most_a_quarter_and_needs_its_cause(): void
    {
        $employee = $this->employee(['basic_salary' => 1000000]);
        $loss = ['payroll_month' => '2026-09', 'employee_id' => $employee->id, 'kind' => 'Deduction for overpayment or loss'];
        $this->post(route('payroll.extras.store'), [...$loss, 'amount' => 100000])->assertSessionHasErrors('note');
        $this->post(route('payroll.extras.store'), [...$loss, 'amount' => 250001, 'note' => 'Cash short'])->assertSessionHasErrors('amount');
        $this->post(route('payroll.extras.store'), [...$loss, 'amount' => 200000, 'note' => 'Cash short'])->assertSessionHasNoErrors();
        $this->post(route('payroll.extras.store'), [...$loss, 'amount' => 60000, 'note' => 'Cash short'])->assertSessionHasErrors('amount');
        $this->put(route('records.update', ['payroll-extra', PayrollExtra::sole()->id]), ['amount' => 260000, 'note' => 'Cash short'])->assertSessionHasErrors('amount');
        $this->assertEquals(800000, $this->salary($employee)->net_pay);
    }

    public function test_leave_follows_the_law_on_new_staff_and_early_births(): void
    {
        $new = $this->employee(['joining_date' => '2026-08-01']);
        $ask = ['employee_id' => $new->id, 'leave_type' => 'Annual', 'leave_from' => '2026-10-05', 'leave_to' => '2026-10-07'];
        $this->post(route('hr.leaves.store'), $ask)->assertSessionHasErrors('leave_type');
        $this->post(route('hr.leaves.store'), [...$ask, 'is_granted' => 1])->assertSessionHasNoErrors();

        $mother = $this->employee();
        $early = ['employee_id' => $mother->id, 'leave_type' => LeaveRules::UNTIL_TERM, 'leave_from' => '2026-09-01', 'leave_to' => '2026-10-20'];
        $this->post(route('hr.leaves.store'), $early)->assertSessionHasErrors('expected_on');
        $this->post(route('hr.leaves.store'), [...$early, 'expected_on' => '2026-10-15'])->assertSessionHasErrors('leave_type');
        $this->post(route('hr.leaves.store'), [...$early, 'leave_to' => '2026-10-15', 'expected_on' => '2026-10-15'])->assertSessionHasNoErrors();
        $this->assertEquals(1100000, $this->salary($mother)->net_pay);
    }

    public function test_leave_travel_allowance_is_due_every_two_years(): void
    {
        $old = $this->employee(['first_name' => 'Rehema', 'joining_date' => '2023-01-01']);
        $this->employee(['first_name' => 'Hamisi', 'joining_date' => '2025-06-01']);
        $this->get(route('hr.index'))->assertOk()->assertSee('Leave travel allowance is due')->assertSee('Never given')->assertSee('Rehema')->assertDontSee('Hamisi');

        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', 'employee_id' => $old->id, 'kind' => 'Leave travel allowance', 'amount' => 200000])->assertSessionHasNoErrors();
        $this->get(route('hr.index'))->assertOk()->assertDontSee('Leave travel allowance is due');
    }

    public function test_a_loan_of_this_institution_is_paid_from_the_salary_and_given_back_when_the_salary_is(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $employee = $this->employee();
        $ask = ['loan_no' => $loan->loan_no, 'first_month' => '2026-09', 'agreed' => 1];
        $this->post(route('payroll.loans.store', $employee), $ask)->assertSessionHasErrors('loan_no');
        $employee->update(['id_number' => $loan->client->id_number]);
        $this->post(route('payroll.loans.store', $employee), array_diff_key($ask, ['agreed' => 1]))->assertSessionHasErrors('agreed');
        $this->post(route('payroll.loans.store', $employee), $ask)->assertSessionHasNoErrors();

        $salary = $this->salary($employee);
        $this->assertEquals(970000, $salary->net_pay);
        $this->approve($salary);
        $payment = LoanRepayment::where('loan_id', $loan->id)->sole();
        $this->assertEquals(130000, $payment->amount);
        $this->assertEquals(0, $loan->schedules()->where('installment_no', 1)->value('balance'));
        $this->get(route('hr.staff.show', $employee))->assertOk()->assertSee('Each installment as it falls due');
        $this->post(route('loans.repayments.reverse', $payment), ['reason' => 'No'])->assertSessionHasErrors('general');

        $this->post(route('payroll.salary.reopen', $salary), ['reason' => 'Wrong days'])->assertSessionHasNoErrors();
        $this->assertEquals(130000, $loan->schedules()->where('installment_no', 1)->value('balance'));
        $this->assertEquals(970000, $salary->refresh()->net_pay);
        $this->assertSame(1, StaffLoan::count());
    }

    public function test_money_spent_for_the_office_is_claimed_paid_and_written_in_the_books(): void
    {
        Storage::fake('local');
        $user = $this->createStaff($this->institution, 'Loan Officer');
        $employee = $this->employee(['user_id' => $user->id]);
        $this->actingAs($user)->post(route('hr.me.claim'), ['spent_on' => '2026-09-20', 'description' => 'Taxi to the bank', 'amount' => 15000, 'file' => UploadedFile::fake()->image('receipt.jpg')])->assertSessionHasNoErrors();
        $claim = StaffClaim::sole();
        $this->get(route('hr.me'))->assertOk()->assertSee('Taxi to the bank');
        $this->get(route('documents.show', $claim->documents()->sole()))->assertOk();
        $this->post(route('hr.claims.pay', $claim), [])->assertForbidden();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('documents.show', $claim->documents()->sole()))->assertForbidden();

        $this->actingAs($this->director)->get(route('hr.claims'))->assertOk()->assertSee('Taxi to the bank');
        $pay = ['coa_id' => Coa::where('type', 'Expense')->where('code', 'like', '5%')->orderBy('code')->value('id'), 'payment_method' => 'Cash', 'paid_on' => '2026-09-30'];
        $this->post(route('hr.claims.pay', $claim), $pay)->assertSessionHasNoErrors();
        $this->assertSame('Paid', $claim->refresh()->status);
        $this->assertEquals(15000, $this->owed('1000'));
        $this->post(route('hr.claims.pay', $claim), $pay)->assertConflict();
        $this->assertSame(1, Expense::count());
        $this->post(route('accounting.expenses.reverse', $claim->expense), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertSame('Reversed', $claim->fresh()->standing());
        $this->assertSame($employee->full_name, $claim->expense->payee);
    }

    public function test_an_appraisal_goes_from_the_employee_to_the_reviewer_and_back(): void
    {
        $user = $this->createStaff($this->institution, 'Loan Officer');
        $employee = $this->employee(['user_id' => $user->id]);
        $goals = [['name' => 'Loans paid on time', 'weight' => 70], ['name' => 'Service', 'weight' => 20]];
        $open = ['title' => 'January to June 2026', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-30', 'employees' => [$employee->id], 'goals' => $goals];
        $this->post(route('hr.appraisals.store'), $open)->assertSessionHasErrors('goals');
        $open['goals'][1]['weight'] = 30;
        $this->post(route('hr.appraisals.store'), $open)->assertSessionHasNoErrors();
        $this->post(route('hr.appraisals.store'), $open)->assertSessionHas('error');
        $appraisal = StaffAppraisal::sole();

        $this->actingAs($user)->post(route('hr.me.appraisal', $appraisal), ['marks' => [5, 4], 'note' => 'A hard half year'])->assertSessionHasNoErrors();
        $this->post(route('hr.appraisals.review', $appraisal), ['marks' => [5, 5], 'note' => 'Me'])->assertForbidden();
        $this->actingAs($this->director)->get(route('hr.appraisals.show', $appraisal))->assertOk()->assertSee('A hard half year');
        $this->post(route('hr.appraisals.review', $appraisal), ['marks' => [3, 4], 'note' => 'Visit late clients sooner'])->assertSessionHasNoErrors();
        $this->assertSame(3.3, $appraisal->refresh()->score);
        $this->assertSame(4.7, $appraisal->weighted('self'));

        $this->actingAs($user)->get(route('hr.me'))->assertOk()->assertSee('Visit late clients sooner');
        $this->post(route('hr.me.appraisal', $appraisal), ['note' => 'Agreed'])->assertSessionHasNoErrors();
        $this->assertSame('Finished', $appraisal->refresh()->stage());
        $this->actingAs($this->director)->post(route('hr.appraisals.review', $appraisal), ['marks' => [1, 1], 'note' => 'Changed'])->assertConflict();
        $this->get(route('hr.appraisals'))->assertOk()->assertSee('3.30 of 5');
    }

    public function test_an_applicant_becomes_an_employee_with_the_papers(): void
    {
        Storage::fake('local');
        $this->post(route('hr.jobs.store'), ['title' => 'Loan Officer', 'department' => 'Credit', 'places' => 1])->assertSessionHasNoErrors();
        $opening = JobOpening::sole();
        $this->post(route('hr.jobs.applicant', $opening), ['first_name' => 'Amina', 'last_name' => 'Said', 'phone' => '0712000111', 'file' => UploadedFile::fake()->create('cv.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $applicant = JobApplicant::sole();
        $this->post(route('hr.jobs.stage', $applicant), ['stage' => 'Interview'])->assertSessionHasErrors('interview_at');
        $this->post(route('hr.jobs.stage', $applicant), ['stage' => 'Interview', 'interview_at' => '2026-10-05 10:00', 'score' => 80])->assertSessionHasNoErrors();
        $this->get(route('hr.jobs'))->assertOk()->assertSee('05 Oct, 10:00');
        $this->post(route('hr.jobs.stage', $applicant), ['stage' => 'Offer'])->assertSessionHasNoErrors();
        $this->get(route('hr.jobs.show', $opening))->assertOk()->assertSee('Hire');
        $this->get(route('hr.staff.create', ['applicant' => $applicant->id]))->assertOk()->assertSee('value="Amina"', false)->assertSee('value="Loan Officer"', false);

        $this->post(route('hr.staff.store'), ['first_name' => 'Amina', 'last_name' => 'Said', 'basic_salary' => 800000, 'pay_method' => 'Mobile_Money', 'phone_network' => array_key_first(config('money_places.networks')), 'phone_money_no' => '0712000111', 'applicant' => $applicant->id])->assertSessionHasNoErrors();
        $employee = PayrollEmployee::where('first_name', 'Amina')->sole();
        $this->assertSame($employee->id, $applicant->refresh()->employee_id);
        $this->assertSame('cv.pdf', $employee->documents()->sole()->name);
        $this->get(route('hr.staff.show', $employee))->assertOk()->assertSee('Still missing on this file')->assertSee('Signed contract');
    }

    public function test_the_office_is_told_before_a_contract_ends(): void
    {
        Notification::fake();
        $this->employee(['contract_ends_on' => '2026-10-30', 'employment_type' => 'Fixed term']);
        $this->employee(['contract_ends_on' => '2026-10-29']);
        $second = $this->createStaff($this->institution, 'Director');
        $event = collect(Schedule::events())->first(fn ($event) => $event->description === 'staff:endings');
        $event->run($this->app);

        Notification::assertSentToTimes($second, Alert::class, 1);
        Notification::assertSentTo($second, Alert::class, fn (Alert $alert) => str_contains(json_encode($alert->toArray($second)), 'Contract ends in 30 days'));
    }

    public function test_the_year_paper_and_the_lists_for_returns_open(): void
    {
        $user = $this->createStaff($this->institution, 'Loan Officer');
        $employee = $this->employee(['user_id' => $user->id, 'nssf_no' => 'NSSF-77', 'tin' => '100-200-300'], statutory: true);
        StaffLoan::create(['employee_id' => $employee->id, 'institution_id' => $this->institution->id, 'lender' => 'HESLB', 'reference_no' => 'S0101', 'percent_of_basic' => 15, 'first_month' => '2026-09', 'status' => 'Active']);
        $this->approve($this->salary($employee));

        foreach (['tra' => '100-200-300', 'nssf' => 'NSSF-77', 'wcf' => 'Neema', 'heslb' => 'S0101'] as $body => $has) {
            $this->assertStringContainsString($has, $this->get(route('payroll.statutory.file', ['body' => $body, 'month' => '2026-09']))->assertOk()->streamedContent(), $body);
        }
        $this->assertStringStartsWith('%PDF', $this->get(route('payroll.year', [$employee, 2026]))->assertOk()->getContent());
        $this->get(route('payroll.year', [$employee, 2025]))->assertNotFound();
        $this->actingAs($user)->get(route('hr.me.year', 2026))->assertOk();
    }

    public function test_days_and_lowest_pay_come_from_the_rules(): void
    {
        $this->assertSame(['2026-10-07', '2026-10-31', '2026-10-31', '2026-10-15'], array_map(fn (string $body) => PayRules::dueOn($body, '2026-09')->toDateString(), ['tra', 'nssf', 'wcf', 'heslb']));
        $half = $this->employee(['weekly_hours' => 22.5]);
        $this->assertSame(349500.0, PayRules::minimumFor($half, '2026-09', 'micro'));
        $this->assertNull(PayRules::minimumFor($half, '2025-12', 'micro'));
    }

    public function test_another_institution_cannot_touch_any_of_it(): void
    {
        $employee = $this->employee();
        $salary = $this->approve($this->salary($employee));
        $this->post(route('hr.jobs.store'), ['title' => 'Cashier', 'places' => 1]);
        $opening = JobOpening::sole();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        // Every request starts in a new process; here the one before would still be remembered.
        Tenant::clear();

        $this->post(route('hr.staff.pay', $employee), ['basic_salary' => 1, 'effective_from' => '2026-09-01', 'reason' => 'x'])->assertNotFound();
        $this->post(route('payroll.salary.reopen', $salary), ['reason' => 'x'])->assertNotFound();
        $this->get(route('hr.jobs.show', $opening))->assertNotFound();
        $this->assertSame(0, StaffPay::withoutGlobalScopes()->count());
    }
}
