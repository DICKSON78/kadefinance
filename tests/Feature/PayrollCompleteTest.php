<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\StaffLoan;
use App\Models\User;
use App\Services\Payroll;
use App\Services\StaffExit;
use App\Support\AppSetup;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class PayrollCompleteTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        // September 2026 has 22 working days.
        $this->travelTo('2026-09-30 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        AppSetup::run($this->institution);
    }

    /** @param  array<string, mixed>  $attributes */
    private function employee(array $attributes = [], bool $statutory = true): PayrollEmployee
    {
        $employee = PayrollEmployee::create([
            'emp_no' => 'E-'.uniqid(), 'first_name' => 'Neema', 'last_name' => 'Kileo', 'basic_salary' => 1000000,
            'joining_date' => '2020-01-01', 'status' => 'Active', 'institution_id' => $this->institution->id, ...$attributes,
        ]);
        PayrollEmployeePayhead::where('employee_id', $employee->id)->delete();
        foreach ($statutory ? PayrollPayhead::whereIn('category', ['stat-paye', 'stat-nssf-emp', 'stat-emp-nssf'])->get() : [] as $payhead) {
            PayrollEmployeePayhead::create(['employee_id' => $employee->id, 'payhead_id' => $payhead->id, 'amount' => 0, 'effective_from' => '2020-01-01', 'is_active' => true]);
        }

        return $employee;
    }

    private function salary(PayrollEmployee $employee, string $month = '2026-09'): PayrollSalary
    {
        app(Payroll::class)->run($month);

        return $this->draft($employee, $month);
    }

    private function draft(PayrollEmployee $employee, string $month = '2026-09'): PayrollSalary
    {
        return PayrollSalary::where('employee_id', $employee->id)->where('payroll_month', $month)->where('status', '!=', 'Cancelled')->sole();
    }

    private function line(PayrollSalary $salary, string $name): float
    {
        return (float) $salary->breakdowns()->where('payhead_name', 'like', $name.'%')->sum('amount');
    }

    /** @param  array<string, mixed>  $data */
    private function extra(array $data): PayrollExtra
    {
        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', ...$data])->assertSessionHasNoErrors();

        return PayrollExtra::latest('id')->first();
    }

    private function allowance(PayrollEmployee $employee, float $amount, bool $taxed, bool $pension = false): PayrollPayhead
    {
        $this->post(route('payroll.payheads.store'), ['code' => 'A'.uniqid(), 'name' => 'Transport', 'type' => 'Earning', ...($taxed ? ['is_taxable' => 1] : []), ...($pension ? ['is_pf_applicable' => 1] : [])])->assertSessionHasNoErrors();
        $payhead = PayrollPayhead::latest('id')->first();
        $this->post(route('payroll.pay_structure.store', $employee), ['payhead_id' => $payhead->id, 'amount' => $amount, 'effective_from' => '2026-01-01'])->assertSessionHasNoErrors();

        return $payhead;
    }

    public function test_only_taxable_allowances_raise_the_tax(): void
    {
        $plain = $this->employee();
        $taxed = $this->employee();
        $free = $this->employee();
        $this->allowance($taxed, 200000, true);
        $this->allowance($free, 200000, false);

        // 1,000,000 less NSSF 100,000: 20,000 + 48,000 + 25% of 140,000.
        $this->assertSame(103000.0, $this->line($this->salary($plain), 'PAYE'));
        // 1,100,000: 20,000 + 48,000 + 60,000 + 30% of 100,000.
        $this->assertSame(158000.0, $this->line($this->draft($taxed), 'PAYE'));
        $this->assertSame(103000.0, $this->line($this->draft($free), 'PAYE'));
        $this->assertEquals([900000, 1200000], [$this->draft($free)->taxable_pay, $this->draft($free)->gross_pay]);
    }

    /** @return array<string, array{string, float}> */
    public static function hourly(): array
    {
        // 1,000,000 / (4.333 x 45) = 5,128.60 an hour.
        return ['overtime' => ['Overtime', 76929.0], 'at night' => ['Overtime at night', 80775.45], 'holiday' => ['Work on a rest day or holiday', 102572.0], 'night work' => ['Night work allowance', 2564.3]];
    }

    #[DataProvider('hourly')]
    public function test_hours_are_priced_by_law(string $kind, float $expected): void
    {
        $extra = $this->extra(['employee_id' => $this->employee()->id, 'kind' => $kind, 'hours' => 10]);

        $this->assertEqualsWithDelta($expected, (float) $extra->amount, 1);
    }

    public function test_overtime_above_the_limit_is_refused(): void
    {
        $employee = $this->employee();
        $this->extra(['employee_id' => $employee->id, 'kind' => 'Overtime', 'hours' => 40]);

        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', 'employee_id' => $employee->id, 'kind' => 'Overtime at night', 'hours' => 16])->assertSessionHasErrors('hours');
        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', 'kind' => 'Overtime', 'hours' => 1])->assertSessionHasErrors('employee_id');
        $this->assertSame(1, PayrollExtra::count());
    }

    public function test_a_bonus_is_taxed_over_the_year_and_only_in_its_month(): void
    {
        $employee = $this->employee();
        $this->extra(['employee_id' => $employee->id, 'kind' => 'Bonus', 'amount' => 1200000]);
        $salary = $this->salary($employee);

        // 900,000 a month plus 100,000 a month: 25% of 1,200,000 on top. NSSF stays on the salary.
        $this->assertSame(403000.0, $this->line($salary, 'PAYE'));
        $this->assertEquals(2200000 - 403000 - 100000, $salary->net_pay);

        $this->travelTo('2026-10-31');
        $this->assertEquals(1000000, $this->salary($employee, '2026-10')->gross_pay);
    }

    public function test_an_extra_changes_the_draft_and_is_closed_after_approval(): void
    {
        $employee = $this->employee([], false);
        $salary = $this->salary($employee);
        $extra = $this->extra(['employee_id' => $employee->id, 'kind' => 'Allowance', 'amount' => 50000]);
        $this->assertEquals(1050000, $salary->refresh()->net_pay);

        $extra->update(['amount' => 70000]);
        $this->assertEquals(1070000, $salary->refresh()->net_pay);
        $extra->delete();
        $this->assertEquals(1000000, $salary->refresh()->net_pay);

        $loss = $this->extra(['employee_id' => $employee->id, 'kind' => 'Deduction for overpayment or loss', 'amount' => 30000, 'note' => 'Lost a phone of the office']);
        $this->post(route('payroll.salary.approve', $salary))->assertSessionHasNoErrors();
        $this->assertEquals(970000, $salary->refresh()->net_pay);
        $this->assertEquals(0, JournalEntryLine::where('journal_id', $salary->journal_id)->sum('debit') - JournalEntryLine::where('journal_id', $salary->journal_id)->sum('credit'));

        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', 'employee_id' => $employee->id, 'kind' => 'Bonus', 'amount' => 1])->assertSessionHasErrors('general');
        $this->delete(route('records.destroy', ['payroll-extra', $loss->id]));
        $this->assertModelExists($loss);
    }

    public function test_everyone_gets_a_bonus_at_once(): void
    {
        [$one, $two] = [$this->employee([], false), $this->employee([], false)];
        $this->employee(['status' => 'Inactive'], false);
        $this->extra(['kind' => 'Bonus', 'amount' => 100000]);

        $this->assertEqualsCanonicalizing([$one->id, $two->id], PayrollExtra::pluck('employee_id')->all());
    }

    public function test_heslb_is_kept_until_it_is_paid_and_handed_over(): void
    {
        $employee = $this->employee();
        $this->post(route('payroll.loans.store', $employee), ['lender' => 'HESLB', 'percent_of_basic' => 15, 'opening_balance' => 200000, 'first_month' => '2026-08'])->assertSessionHasNoErrors();
        $loan = StaffLoan::sole();

        $august = $this->salary($employee, '2026-08');
        $this->assertSame(150000.0, $this->line($august, 'HESLB'));
        $this->assertSame(50000.0, $this->line($this->salary($employee), 'HESLB'));
        $this->assertSame(200000.0, $loan->balance());

        $this->post(route('payroll.salary.approve', $august))->assertSessionHasNoErrors();
        $this->assertSame(50000.0, $loan->balance());
        $this->get(route('payroll.statutory', ['month' => '2026-08']))->assertOk()->assertSee('HESLB loans');
        $this->post(route('payroll.statutory.pay'), ['month' => '2026-08', 'body' => 'heslb', 'paid_on' => '2026-09-10', 'payment_method' => 'Bank'])->assertSessionHas('success');
        $this->assertJournal(['2300' => 150000.0, '1100' => -150000.0], 'statutory_payment');

        $this->delete(route('records.destroy', ['staff-loan', $loan->id]));
        $this->assertModelExists($loan);
    }

    public function test_loans_never_take_more_than_is_left(): void
    {
        $employee = $this->employee(['basic_salary' => 300000]);
        $this->post(route('payroll.loans.store', $employee), ['lender' => 'SACCOS', 'monthly_amount' => 900000, 'first_month' => '2026-09'])->assertSessionHasNoErrors();
        $this->post(route('payroll.loans.store', $employee), ['lender' => 'Bank', 'first_month' => '2026-09'])->assertSessionHasErrors();

        $this->assertEquals(0, $this->salary($employee)->net_pay);
    }

    public function test_an_allowance_starts_and_stops_on_its_dates(): void
    {
        $employee = $this->employee([], false);
        $payhead = $this->allowance($employee, 50000, true);
        $this->post(route('payroll.pay_structure.store', $employee), ['payhead_id' => $payhead->id, 'amount' => 80000, 'effective_from' => '2026-10-01'])->assertSessionHasNoErrors();
        $this->assertEquals(1050000, $this->salary($employee)->gross_pay);

        $this->travelTo('2026-10-31');
        $this->assertEquals(1080000, $this->salary($employee, '2026-10')->gross_pay);
        $assign = $employee->payheads()->latest('id')->first();
        $this->post(route('payroll.pay_structure.stop', [$employee, $assign]), ['effective_to' => '2026-10-31'])->assertSessionHasNoErrors();
        $this->travelTo('2026-11-30');
        $this->assertEquals(1000000, $this->salary($employee, '2026-11')->gross_pay);
        $this->get(route('payroll.pay_structure', $employee))->assertOk()->assertSee('Ended');
    }

    /** @return array<string, array{string, string, float, float, float}> */
    public static function exits(): array
    {
        // A day is 1,000,000 / (4.333 x 5) = 46,157.40; six full years.
        return [
            'position closed' => ['Position closed', 'paid', 1938610.66, 1000000, 0], 'resigned without notice' => ['Resigned', 'owed', 0, 0, 1000000], 'misconduct' => ['Dismissed for misconduct', 'worked', 0, 0, 0],
        ];
    }

    #[DataProvider('exits')]
    public function test_final_dues_follow_the_reason(string $kind, string $notice, float $severance, float $paid, float $owed): void
    {
        $dues = app(StaffExit::class)->propose($this->employee(), today()->toImmutable(), $kind, $notice, 5)['amounts'];

        $this->assertEqualsWithDelta($severance, $dues['Severance pay'], 1);
        $this->assertEquals([$paid, $owed], [$dues['Pay in place of notice'], $dues['Notice not worked']]);
        // 1 January to 30 September is 273 days: 21 days of leave.
        $this->assertEqualsWithDelta(21 * 46157.4, $dues['Leave not taken'], 1);
    }

    public function test_severance_stops_at_ten_years(): void
    {
        $dues = app(StaffExit::class)->propose($this->employee(['joining_date' => '2005-01-01']), today()->toImmutable(), 'Position closed', 'worked', 5)['amounts'];

        $this->assertEqualsWithDelta(70 * 46157.4, $dues['Severance pay'], 2);
    }

    public function test_the_last_salary_carries_the_dues_and_the_login_is_closed(): void
    {
        $user = $this->createStaff($this->institution, 'Cashier');
        $employee = $this->employee(['user_id' => $user->id]);
        $this->post(route('hr.advances.store'), ['employee_id' => $employee->id, 'amount' => 300000, 'months' => 3, 'first_month' => '2026-09', 'agreed' => 1])->assertSessionHasNoErrors();
        $this->post(route('hr.advances.approve', $employee->advances()->sole()), ['payment_method' => 'Cash', 'paid_on' => '2026-09-01'])->assertSessionHasNoErrors();
        $salary = $this->salary($employee);
        $this->assertSame(100000.0, $this->line($salary, 'Salary advance'));

        $this->get(route('hr.staff.leaving', $employee).'?kind=Position+closed&notice=paid&last_day=2026-09-30&days=5')->assertOk()->assertSee('6 full years')->assertSee('300,000');
        $this->post(route('hr.staff.leave', $employee), [
            'last_day' => '2026-09-30', 'kind' => 'Position closed', 'notice' => 'paid', 'days' => 5, 'amounts' => ['Severance pay' => 1200000, 'Pay in place of notice' => 1000000, 'Transport home' => 50000],
        ])->assertSessionHasNoErrors();

        $salary->refresh();
        $this->assertEquals(3250000, $salary->gross_pay);
        $this->assertSame(300000.0, $this->line($salary, 'Salary advance'));
        // NSSF on 2,000,000. Tax: 800,000 a month gives 78,000; 2,200,000 over 72 months stays in the 25% band.
        $this->assertEqualsWithDelta(78000 + 550000, $this->line($salary, 'PAYE'), 1);
        $this->assertSame('Inactive', $employee->refresh()->status);
        $this->assertFalse((bool) $user->refresh()->is_active);
        $this->get(route('hr.staff.certificate', $employee))->assertOk()->assertSee('30 September 2026')->assertDontSee('Position closed');
        $this->get(route('hr.staff.show', $employee))->assertOk()->assertSee('Position closed')->assertSee('Bring back');

        $this->post(route('hr.staff.back', $employee))->assertSessionHas('success');
        $this->assertEquals(1000000, $salary->refresh()->gross_pay);
        $this->assertTrue((bool) $user->refresh()->is_active);
        $this->assertSame('Active', $employee->refresh()->status);
    }

    public function test_leaving_cancels_later_drafts_and_respects_approved_ones(): void
    {
        $employee = $this->employee([], false);
        $september = $this->salary($employee);
        $this->post(route('hr.staff.leave', $employee), $leave = ['last_day' => '2026-08-31', 'kind' => 'Resigned', 'notice' => 'worked', 'days' => 5])->assertSessionHasNoErrors();
        $this->assertSame('Cancelled', $september->refresh()->status);

        $other = $this->employee([], false);
        $this->post(route('payroll.salary.approve', $this->salary($other)))->assertSessionHasNoErrors();
        $this->post(route('hr.staff.leave', $other), $leave)->assertSessionHasErrors('last_day');
        $this->assertSame('Active', $other->refresh()->status);
    }

    public function test_the_nightly_job_takes_leavers_off_the_staff(): void
    {
        $employee = $this->employee([], false);
        $this->post(route('hr.staff.leave', $employee), ['last_day' => '2026-10-15', 'kind' => 'Resigned', 'notice' => 'worked', 'days' => 5])->assertSessionHasNoErrors();
        $this->assertSame('Active', $employee->refresh()->status);

        $this->travelTo('2026-10-16 00:10');
        $this->artisan('schedule:test', ['--name' => 'staff:left'])->assertSuccessful();
        $this->assertSame('Inactive', $employee->refresh()->status);
    }

    public function test_reports_show_lines_changes_and_the_year(): void
    {
        $employee = $this->employee();
        $august = $this->salary($employee, '2026-08');
        $this->extra(['employee_id' => $employee->id, 'kind' => 'Overtime', 'hours' => 10]);
        $this->salary($employee);
        $this->employee(['first_name' => 'Asha', 'joining_date' => '2026-09-01']);
        app(Payroll::class)->run('2026-09');
        $this->post(route('payroll.salary.approve', $august))->assertSessionHasNoErrors();

        $this->get(route('payroll.reports', ['month' => '2026-09']))->assertOk()->assertSee('Overtime')->assertSee('PAYE')->assertDontSee('10 hours');
        $this->get(route('payroll.reports', ['changes', 'month' => '2026-09']))->assertOk()->assertSee('Overtime +76,9')->assertSee('No salary the month before');
        $this->get(route('payroll.reports', ['year', 'year' => 2026]))->assertOk()->assertSee('103,000')->assertDontSee('Asha');
        foreach (['register', 'changes', 'year'] as $report) {
            $this->assertStringContainsString('Neema Kileo', $this->get(route('payroll.reports', [$report, 'month' => '2026-09', 'year' => 2026, 'csv' => 1]))->assertOk()->streamedContent());
        }
    }

    public function test_other_institutions_and_roles_are_kept_out(): void
    {
        $employee = $this->employee([], false);
        $this->extra(['employee_id' => $employee->id, 'kind' => 'Bonus', 'amount' => 777000]);

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
        $this->get(route('payroll.reports'))->assertForbidden();
        $this->post(route('payroll.loans.store', $employee), [])->assertForbidden();
        $this->get(route('hr.staff.leaving', $employee))->assertForbidden();

        Tenant::clear(); // a new request starts without a tenant
        $other = $this->createInstitution('OTH');
        $this->actingAs($this->createStaff($other, 'Director'));
        $this->get(route('hr.staff.leaving', $employee))->assertNotFound();
        $this->post(route('payroll.loans.store', $employee), [])->assertNotFound();
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertDontSee('777,000');
        $this->post(route('payroll.extras.store'), ['payroll_month' => '2026-09', 'employee_id' => $employee->id, 'kind' => 'Bonus', 'amount' => 5])->assertSessionHasErrors('employee_id');
    }

    public function test_the_payroll_screens_open(): void
    {
        $employee = $this->employee();
        $this->post(route('payroll.loans.store', $employee), ['lender' => 'HESLB', 'percent_of_basic' => 15, 'first_month' => '2026-09']);
        $this->extra(['employee_id' => $employee->id, 'kind' => 'Overtime', 'hours' => 4]);
        $salary = $this->salary($employee);

        $this->post(route('payroll.recalculate'), ['month' => '2026-09'])->assertSessionHas('success');
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('Overtime, bonuses')->assertSee('Work out again');
        $this->get(route('payroll.payheads'))->assertOk()->assertSee('Counts for NSSF');
        $this->get(route('hr.staff.show', $employee))->assertOk()->assertSee('15% of basic salary')->assertSee('Leaves work');
        $this->get(route('hr.staff.edit', $employee))->assertOk();
        $this->get(route('records.edit', ['staff-loan', StaffLoan::sole()->id]))->assertOk();
        $this->get(route('payroll.payslip', $salary))->assertOk()->assertSee('HESLB loan');
    }
}
