<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\FixedAsset;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\StaffAdvance;
use App\Models\User;
use App\Support\AppSetup;
use App\Support\LeaveRules;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class StaffManagementTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        // September 2026 has 22 working days and starts on a Tuesday.
        $this->travelTo('2026-09-30 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $attributes */
    private function employee(array $attributes = []): PayrollEmployee
    {
        return PayrollEmployee::create([
            'emp_no' => 'E-'.uniqid(), 'first_name' => 'Neema', 'last_name' => 'Kileo', 'gender' => 'Female', 'basic_salary' => 2200000,
            'joining_date' => '2025-01-01', 'status' => 'Active', 'institution_id' => $this->institution->id, ...$attributes,
        ]);
    }

    private function leave(PayrollEmployee $employee, string $type, string $from, string $to, string $status = 'Approved'): PayrollLeave
    {
        return PayrollLeave::create([
            'employee_id' => $employee->id, 'leave_type' => $type, 'leave_from' => $from, 'leave_to' => $to, 'status' => $status,
            'total_days' => (int) now()->parse($from)->diffInDays($to) + 1, 'institution_id' => $this->institution->id,
        ]);
    }

    private function salary(PayrollEmployee $employee, string $month = '2026-09'): PayrollSalary
    {
        $this->post(route('payroll.process'), ['payroll_month' => $month])->assertSessionHasNoErrors();

        return PayrollSalary::where('employee_id', $employee->id)->where('payroll_month', $month)->sole();
    }

    private function advance(PayrollEmployee $employee, float $amount, int $months): StaffAdvance
    {
        $this->post(route('hr.advances.store'), ['employee_id' => $employee->id, 'amount' => $amount, 'months' => $months, 'first_month' => '2026-08', 'agreed' => 1])->assertSessionHasNoErrors();
        $advance = StaffAdvance::latest('id')->first();
        $this->post(route('hr.advances.approve', $advance), ['payment_method' => 'Cash', 'paid_on' => '2026-08-01'])->assertSessionHasNoErrors();

        return $advance->refresh();
    }

    public function test_an_employee_gets_a_number_and_can_be_corrected(): void
    {
        $this->post(route('hr.staff.store'), ['first_name' => 'Asha', 'last_name' => 'Juma', 'nssf_no' => 'N-1', 'basic_salary' => 500000])->assertSessionHasNoErrors();
        $employee = PayrollEmployee::sole();

        $this->assertSame('EMP-001', $employee->emp_no);
        $this->put(route('hr.staff.update', $employee), ['first_name' => 'Asha', 'last_name' => 'Said', 'contract_ends_on' => '2026-12-31'])->assertRedirect(route('hr.staff.show', $employee));
        $this->assertSame(['Said', 'EMP-001'], [$employee->refresh()->last_name, $employee->emp_no]);
    }

    public function test_another_institution_may_use_the_same_number_but_not_open_the_file(): void
    {
        $other = $this->createInstitution('OTH');
        $foreign = $this->employee(['emp_no' => 'E-1', 'institution_id' => $other->id]);

        $this->post(route('hr.staff.store'), ['emp_no' => 'E-1', 'first_name' => 'Asha'])->assertSessionHasNoErrors();
        $this->post(route('hr.staff.store'), ['emp_no' => 'E-1', 'first_name' => 'Juma'])->assertSessionHasErrors('emp_no');
        $this->get(route('hr.staff.show', $foreign))->assertNotFound();
        $this->post(route('hr.leaves.store'), ['employee_id' => $foreign->id, 'leave_type' => 'Annual', 'leave_from' => '2026-10-01', 'leave_to' => '2026-10-02'])->assertSessionHasErrors('employee_id');
    }

    public function test_every_page_opens(): void
    {
        $employee = $this->employee(['user_id' => $this->director->id, 'dob' => '1990-05-01', 'contract_ends_on' => '2026-10-20']);
        $this->leave($employee, 'Annual', '2026-09-28', '2026-10-02');
        $this->leave($employee, 'Annual', '2026-11-02', '2026-11-03', 'Pending');
        $this->advance($employee, 300000, 3);
        $this->post(route('hr.staff.records.store', $employee), ['type' => 'Appraisal', 'happened_on' => '2026-09-01', 'title' => 'Half year', 'rating' => 4])->assertSessionHasNoErrors();

        $this->get(route('hr.index'))->assertOk()->assertSee('20 Oct 2026');
        $this->get(route('hr.staff.show', $employee))->assertOk()->assertSee('Half year');
        foreach (['hr.staff.index', 'hr.staff.create', 'hr.attendance', 'hr.leaves', 'hr.advances', 'hr.me'] as $route) {
            $this->get(route($route))->assertOk();
        }
        foreach (['hr.staff.edit', 'hr.staff.particulars'] as $route) {
            $this->get(route($route, $employee))->assertOk()->assertSee('Neema');
        }
    }

    /** @return array<string, array{string, string, string, float}> */
    public static function leaveInPayroll(): array
    {
        return [
            'annual leave is paid' => ['Annual', '2026-09-01', '2026-09-14', 2200000],
            'maternity leave is paid' => ['Maternity', '2026-09-01', '2026-11-23', 2200000],
            'unpaid leave costs its working days only' => ['Unpaid', '2026-09-04', '2026-09-07', 2000000],
            'sick leave is on half pay after 63 days' => ['Sick', '2026-06-30', '2026-09-30', 1100000],
        ];
    }

    #[DataProvider('leaveInPayroll')]
    public function test_leave_is_paid_as_the_law_says(string $type, string $from, string $to, float $gross): void
    {
        $employee = $this->employee();
        $this->leave($employee, $type, $from, $to);

        $this->assertEqualsWithDelta($gross, (float) $this->salary($employee)->gross_pay, 0.01);
    }

    public function test_absence_and_a_late_start_are_cut_from_the_salary(): void
    {
        $absent = $this->employee();
        $joined = $this->employee(['joining_date' => '2026-09-16']);
        $this->post(route('hr.attendance.store'), ['day' => '2026-09-10', 'staff' => [$absent->id => ['status' => 'Absent', 'time_in' => '08:00'], $joined->id => ['status' => '']]])->assertSessionHasNoErrors();
        // Saving the day again corrects it instead of adding a second entry.
        $this->post(route('hr.attendance.store'), ['day' => '2026-09-10', 'staff' => [$absent->id => ['status' => 'Absent']]])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('staff_attendances', 1);
        $this->assertEqualsWithDelta(2100000, (float) $this->salary($absent)->gross_pay, 0.01);
        $this->assertEqualsWithDelta(1100000, (float) PayrollSalary::where('employee_id', $joined->id)->sole()->gross_pay, 0.01);
    }

    public function test_a_cancelled_salary_can_be_processed_again(): void
    {
        $employee = $this->employee();
        $this->post(route('payroll.salary.cancel', $this->salary($employee)));
        $employee->update(['basic_salary' => 1000000]);

        $this->assertEqualsWithDelta(1000000, (float) $this->salary($employee)->gross_pay, 0.01);
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function leaveRequests(): array
    {
        return [
            'all annual days' => ['Annual', '2026-10-01', '2026-10-28', true],
            'one day too many' => ['Annual', '2026-10-01', '2026-10-29', false],
            'unpaid beyond a month' => ['Unpaid', '2026-10-01', '2026-10-31', false],
            'paternity for a woman' => ['Paternity', '2026-10-01', '2026-10-02', false],
        ];
    }

    #[DataProvider('leaveRequests')]
    public function test_a_request_stays_within_the_leave_an_employee_has(string $type, string $from, string $to, bool $allowed): void
    {
        $response = $this->post(route('hr.leaves.store'), ['employee_id' => $this->employee()->id, 'leave_type' => $type, 'leave_from' => $from, 'leave_to' => $to]);

        $allowed ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('leave_type');
        $this->assertDatabaseCount('payroll_leaves', $allowed ? 1 : 0);
    }

    public function test_leave_cannot_overlap_and_a_new_cycle_starts_with_all_days(): void
    {
        $employee = $this->employee();
        $this->leave($employee, 'Annual', '2026-10-05', '2026-10-30');

        $this->post(route('hr.leaves.store'), ['employee_id' => $employee->id, 'leave_type' => 'Compassionate', 'leave_from' => '2026-10-30', 'leave_to' => '2026-10-31'])->assertSessionHasErrors('leave_type');
        $this->assertSame(2, LeaveRules::balances($employee->refresh())['Annual']['left']);
        // Two days of the year before may still be taken within six months.
        $this->assertSame(30, LeaveRules::balances($employee, now()->parse('2027-01-01'))['Annual']['left']);
        $this->assertSame(28, LeaveRules::balances($employee, now()->parse('2027-07-02'))['Annual']['left']);
    }

    public function test_staff_ask_for_leave_themselves_and_somebody_else_decides(): void
    {
        $accountant = $this->createStaff($this->institution, 'Accountant');
        $employee = $this->employee(['user_id' => $accountant->id]);

        $this->actingAs($accountant)->post(route('hr.me.leave'), ['leave_type' => 'Annual', 'leave_from' => '2026-10-05', 'leave_to' => '2026-10-09'])->assertSessionHasNoErrors();
        $leave = PayrollLeave::sole();
        $this->assertSame(1, $this->director->notifications()->count());

        $this->post(route('hr.leaves.approve', $leave))->assertForbidden();
        $this->actingAs($this->director)->post(route('hr.leaves.approve', $leave))->assertSessionHasNoErrors();
        $this->assertSame(['Approved', $this->director->id], [$leave->refresh()->status, $leave->approved_by]);
        $this->assertSame(1, $accountant->notifications()->count());
        $this->assertSame(23, LeaveRules::balances($employee->refresh())['Annual']['left']);
    }

    public function test_a_login_sees_only_its_own_work(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $mine = $this->employee(['user_id' => $officer->id]);
        $colleague = $this->employee();
        $own = $this->salary($mine);
        $theirs = PayrollSalary::where('employee_id', $colleague->id)->sole();
        PayrollSalary::query()->update(['status' => 'Paid']);

        $this->actingAs($officer)->get(route('hr.me'))->assertOk();
        $this->get(route('hr.me.payslip', $own))->assertOk();
        $this->get(route('hr.me.payslip', $theirs))->assertNotFound();
        $this->get(route('hr.staff.index'))->assertForbidden();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('hr.me'))->assertForbidden();
    }

    public function test_clocking_in_and_out_fills_the_attendance_of_the_day(): void
    {
        $employee = $this->employee(['user_id' => $this->director->id]);

        $this->post(route('hr.me.clock'))->assertSessionHasNoErrors();
        $this->travelTo('2026-09-30 17:05');
        $this->post(route('hr.me.clock'))->assertSessionHasNoErrors();
        $this->post(route('hr.me.clock'))->assertConflict();

        $entry = $employee->attendances()->sole();
        $this->assertSame(['09:00', '17:05'], [substr($entry->time_in, 0, 5), substr($entry->time_out, 0, 5)]);
    }

    public function test_an_advance_is_paid_out_and_taken_back_from_the_salaries(): void
    {
        $employee = $this->employee();
        $advance = $this->advance($employee, 300000, 2);
        $this->assertJournal(['1950' => 300000, '1000' => -300000], 'staff_advance', $advance->id);

        $august = $this->salary($employee, '2026-08');
        $this->assertEqualsWithDelta(2050000, (float) $august->net_pay, 0.01);
        $this->assertEqualsWithDelta(300000, $advance->balance(), 0.01);
        $this->post(route('payroll.salary.approve', $august))->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(150000, $advance->balance(), 0.01);

        $september = $this->salary($employee);
        $this->post(route('hr.advances.pay', $advance), ['amount' => 1000, 'paid_on' => '2026-09-30', 'payment_method' => 'Cash'])->assertSessionHasErrors('amount');
        $this->post(route('payroll.salary.approve', $september));
        $this->assertSame('Repaid', $advance->refresh()->status);
    }

    public function test_an_advance_never_takes_more_than_the_salary(): void
    {
        // The advance was within what the salary could give back; the salary fell afterwards.
        $this->post(route('hr.setup.update'), ['week' => 5, 'sector' => 'micro', 'heslb_day' => 15, 'advance_times' => 1, 'advance_part' => 100, 'rest_minutes' => 60])->assertSessionHasNoErrors();
        $employee = $this->employee(['basic_salary' => 500000]);
        $advance = $this->advance($employee, 500000, 1);
        $employee->update(['basic_salary' => 200000]);

        $this->assertEqualsWithDelta(0, (float) $this->salary($employee)->net_pay, 0.01);
        $this->post(route('hr.advances.pay', $advance), ['amount' => 300000, 'paid_on' => '2026-09-30', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertJournal(['1100' => 300000, '1950' => -300000], 'staff_advance_payment');
    }

    public function test_an_advance_needs_the_employees_agreement(): void
    {
        $this->post(route('hr.advances.store'), ['employee_id' => $this->employee()->id, 'amount' => 100000, 'months' => 1, 'first_month' => '2026-10'])->assertSessionHasErrors('agreed');
    }

    public function test_staff_documents_are_private(): void
    {
        Storage::fake('local');
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $employee = $this->employee(['user_id' => $officer->id]);
        $this->post(route('documents.store', ['staff', $employee->id]), ['type' => 'Contract', 'file' => UploadedFile::fake()->create('contract.pdf', 100, 'application/pdf')])->assertSessionHasNoErrors();
        $this->post(route('documents.store', ['staff', $employee->id]), ['type' => 'Contract', 'file' => UploadedFile::fake()->create('page.html', 1, 'text/html')])->assertSessionHasErrors('file');
        $document = Document::sole();
        Storage::disk('local')->assertExists($document->path);

        $this->actingAs($officer)->get(route('documents.show', $document))->assertOk();
        $this->delete(route('documents.destroy', $document))->assertForbidden();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('documents.show', $document))->assertForbidden();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('documents.show', $document))->assertNotFound();

        Tenant::clear();
        $this->actingAs($this->director)->delete(route('documents.destroy', $document))->assertRedirect();
        Storage::disk('local')->assertMissing($document->path);
    }

    public function test_an_asset_is_bought_written_off_and_sold(): void
    {
        $this->post(route('accounting.assets.store'), ['name' => 'Laptop', 'category' => 'Computers', 'cost' => 1300000, 'residual_value' => 100000, 'life_months' => 12, 'purchased_on' => '2026-07-10', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $asset = FixedAsset::sole();
        $this->assertJournal(['1710' => 1300000, '1100' => -1300000], 'asset_purchase', $asset->id);

        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-10'])->assertSessionHasErrors('month');
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-09'])->assertSessionHas('success');
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-09'])->assertSessionHas('error');
        $this->assertSame(3, $asset->depreciations()->count());
        $this->assertEqualsWithDelta(1000000, $asset->refresh()->bookValue(), 0.01);
        $this->get(route('accounting.assets'))->assertOk()->assertSee('Laptop');

        $this->post(route('accounting.assets.dispose', $asset), ['disposed_on' => '2026-09-30', 'disposal_proceeds' => 900000, 'disposal_method' => 'Cash', 'disposal_note' => 'Sold'])->assertSessionHasNoErrors();
        $this->assertJournal(['1710' => -1300000, '1810' => 300000, '1000' => 900000, '6800' => 100000], 'asset_disposal', $asset->id);
        $this->post(route('accounting.assets.dispose', $asset), ['disposed_on' => '2026-09-30', 'disposal_proceeds' => 1, 'disposal_method' => 'Cash', 'disposal_note' => 'Again'])->assertConflict();
    }

    public function test_an_asset_already_in_the_books_is_written_off_only_for_what_is_left(): void
    {
        $this->post(route('accounting.assets.store'), ['name' => 'Desk', 'category' => 'Furniture', 'cost' => 120000, 'life_months' => 12, 'purchased_on' => '2025-10-01', 'payment_method' => 'Books', 'opening_depreciation' => 115000])->assertSessionHasNoErrors();
        $this->post(route('accounting.assets.depreciate'), ['month' => '2026-09']);

        $this->assertDatabaseMissing('journal_entries', ['reference_type' => 'asset_purchase']);
        $this->assertEqualsWithDelta(0, FixedAsset::sole()->bookValue(), 0.01);
    }

    public function test_the_month_is_approved_paid_and_handed_over_in_one_go(): void
    {
        AppSetup::run($this->institution);
        [$one, $two] = [$this->employee(), $this->employee()];
        foreach (PayrollPayhead::whereIn('code', ['PAYE', 'NSSFE', 'NSSFER'])->get() as $payhead) {
            foreach ([$one, $two] as $employee) {
                PayrollEmployeePayhead::create(['employee_id' => $employee->id, 'payhead_id' => $payhead->id, 'effective_from' => '2025-01-01', 'is_active' => true, 'institution_id' => $this->institution->id]);
            }
        }
        $this->salary($one);
        $this->post(route('payroll.pay_all'), ['month' => '2026-09', 'payment_mode' => 'Bank'])->assertSessionHas('error');

        $this->post(route('payroll.approve_all'), ['month' => '2026-09'])->assertSessionHasNoErrors();
        $this->post(route('payroll.pay_all'), ['month' => '2026-09', 'payment_mode' => 'Bank']);
        $this->assertSame(['Paid', 'Paid'], PayrollSalary::pluck('status')->all());
        $this->assertDatabaseCount('journal_entries', 4);

        // 10% of 2,200,000 from the employee and as much from the employer, twice.
        $pay = ['month' => '2026-09', 'body' => 'nssf', 'paid_on' => '2026-09-30', 'payment_method' => 'Bank', 'reference_no' => 'CN-1'];
        $this->post(route('payroll.statutory.pay'), $pay)->assertSessionHas('success');
        $this->assertJournal(['2300' => 880000, '1100' => -880000], 'statutory_payment');
        $this->post(route('payroll.statutory.pay'), $pay)->assertSessionHas('error');
        $this->assertDatabaseCount('statutory_payments', 1);

        $this->post(route('payroll.statutory.pay'), ['body' => 'tra', 'reference_no' => 'cn-1'] + $pay)->assertSessionHasErrors('reference_no');
        $this->post(route('payroll.statutory.pay'), ['body' => 'tra', 'reference_no' => 'CN-2'] + $pay)->assertSessionHas('success');
        $payable = JournalEntryLine::whereHas('coa', fn ($coa) => $coa->where('code', '2500'))->selectRaw('SUM(credit) - SUM(debit) as owed')->value('owed');
        $this->assertEquals(0, $payable);
        $this->get(route('payroll.statutory', ['month' => '2026-09']))->assertOk()->assertSee('CN-1');
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk();
    }
}
