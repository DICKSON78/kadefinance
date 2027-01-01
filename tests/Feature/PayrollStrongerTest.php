<?php

namespace Tests\Feature;

use App\Mail\PlainMessage;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Holiday;
use App\Models\Institution;
use App\Models\NotificationLog;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\StaffAdvance;
use App\Models\StaffAttendance;
use App\Models\User;
use App\Services\Payroll;
use App\Services\Payslips;
use App\Services\SmsService;
use App\Support\AppSetup;
use App\Support\QrCode;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class PayrollStrongerTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-30 09:00');
        Mail::fake();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        AppSetup::run($this->institution);
    }

    /** @param  array<string, mixed>  $attributes */
    private function employee(array $attributes = [], string ...$statutory): PayrollEmployee
    {
        $employee = PayrollEmployee::create([
            'emp_no' => 'E-'.uniqid(), 'first_name' => 'Neema', 'last_name' => 'Kileo', 'gender' => 'Female', 'basic_salary' => 1100000, 'joining_date' => '2020-01-01', 'status' => 'Active',
            'institution_id' => $this->institution->id, ...$attributes,
        ]);
        PayrollEmployeePayhead::where('employee_id', $employee->id)->delete();
        foreach (PayrollPayhead::whereIn('category', $statutory)->get() as $payhead) {
            PayrollEmployeePayhead::create(['employee_id' => $employee->id, 'payhead_id' => $payhead->id, 'amount' => 0, 'effective_from' => '2020-01-01', 'is_active' => true]);
        }

        return $employee;
    }

    private function salary(PayrollEmployee $employee, string $month = '2026-09'): PayrollSalary
    {
        app(Payroll::class)->run($month);

        return PayrollSalary::where('employee_id', $employee->id)->where('payroll_month', $month)->sole();
    }

    private function paid(PayrollEmployee $employee, string $month = '2026-09'): PayrollSalary
    {
        $salary = $this->salary($employee, $month);
        $this->post(route('payroll.salary.approve', $salary))->assertSessionHasNoErrors();
        $this->post(route('payroll.salary.paid', $salary), ['payment_mode' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $salary->refresh()->status);

        return $salary;
    }

    /** @param  array<string, mixed>  $more */
    private function asksAdvance(PayrollEmployee $employee, float $amount, int $months, array $more = [])
    {
        return $this->post(route('hr.advances.store'), ['employee_id' => $employee->id, 'amount' => $amount, 'months' => $months, 'first_month' => '2026-09', 'agreed' => 1, ...$more]);
    }

    private function worked(PayrollEmployee $employee, string $day, string $in, string $out): void
    {
        StaffAttendance::create(['institution_id' => $this->institution->id, 'employee_id' => $employee->id, 'day' => $day, 'status' => 'Present', 'time_in' => $in, 'time_out' => $out]);
    }

    public function test_an_advance_enters_a_draft_that_is_already_open(): void
    {
        $employee = $this->employee();
        $salary = $this->salary($employee);
        $this->asksAdvance($employee, 300000, 2)->assertSessionHasNoErrors();
        $this->assertEquals(1100000, $salary->refresh()->net_pay);

        $advance = StaffAdvance::sole();
        $this->post(route('hr.advances.approve', $advance), ['payment_method' => 'Cash', 'paid_on' => '2026-09-30'])->assertSessionHasNoErrors();
        $this->assertEquals(950000, $salary->refresh()->net_pay);
    }

    public function test_an_advance_stays_within_what_the_salary_can_give_back(): void
    {
        $employee = $this->employee();
        $this->asksAdvance($employee, 3300001, 12)->assertSessionHasErrors('amount');
        $this->asksAdvance($employee, 600000, 1)->assertSessionHasErrors('months');
        $this->asksAdvance($employee, 100000, 1, ['first_month' => '2026-07'])->assertSessionHasErrors('first_month');
        $this->asksAdvance($employee, 1000000, 2)->assertSessionHasNoErrors();
        // The second one is counted together with the first.
        $this->asksAdvance($employee, 400000, 2)->assertSessionHasErrors('months');
        $this->assertSame(1, StaffAdvance::count());

        $this->post(route('hr.setup.update'), ['week' => 5, 'sector' => 'micro', 'heslb_day' => 15, 'advance_times' => 3, 'advance_part' => 70, 'rest_minutes' => 60])->assertSessionHasNoErrors();
        $this->asksAdvance($employee, 400000, 2)->assertSessionHasNoErrors();
    }

    public function test_a_salary_is_approved_only_once(): void
    {
        $salary = $this->salary($this->employee());
        $stale = PayrollSalary::find($salary->id);
        app(Payroll::class)->approve($salary, $this->director->id);

        try {
            app(Payroll::class)->approve($stale, $this->director->id);
            $this->fail('The second approval went through.');
        } catch (\DomainException) {
        }
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_what_does_not_fit_in_a_salary_moves_to_the_next_month(): void
    {
        $employee = $this->employee(['basic_salary' => 500000]);
        PayrollExtra::create(['institution_id' => $this->institution->id, 'employee_id' => $employee->id, 'payroll_month' => '2026-09', 'kind' => 'Pay given too much before', 'amount' => 700000]);
        $salary = $this->salary($employee);
        $this->assertEquals(0, $salary->net_pay);
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('TZS 200,000 does not fit in this salary and moves to the next month');

        $this->post(route('payroll.salary.approve', $salary))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_extras', ['employee_id' => $employee->id, 'payroll_month' => '2026-10', 'amount' => 200000, 'carried_from' => $salary->id]);

        $this->post(route('payroll.salary.reopen', $salary), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertDatabaseMissing('payroll_extras', ['payroll_month' => '2026-10']);
    }

    public function test_new_tax_steps_leave_older_months_alone(): void
    {
        $employee = $this->employee([], 'stat-paye');
        $old = (float) $this->salary($employee)->net_pay;
        $this->assertLessThan(1100000, $old);

        $this->post(route('payroll.rates.bands'), ['starts' => '2026-10', 'from' => [0, 1000000], 'rate' => [0, 50]])->assertSessionHasNoErrors();
        $this->assertEquals($old, $this->salary($employee)->net_pay);
        $this->assertEquals(1050000, $this->salary($employee, '2026-10')->net_pay);
        $this->get(route('payroll.rates'))->assertOk()->assertSee('Coming');

        $this->delete(route('payroll.rates.destroy', ['bands', '2026-10-01']))->assertSessionHasNoErrors();
        $this->assertEquals($old, PayrollSalary::where('payroll_month', '2026-10')->sole()->net_pay);
    }

    /** @param  list<int|null>  $from */
    #[DataProvider('wrongSteps')]
    public function test_wrong_tax_steps_are_refused(array $from, array $rate): void
    {
        $this->post(route('payroll.rates.bands'), ['starts' => '2026-10', 'from' => $from, 'rate' => $rate])->assertSessionHasErrors('from');
        $this->assertDatabaseMissing('paye_bands', ['starts_on' => '2026-10-01']);
    }

    /** @return array<string, array{list<int|null>, list<int|null>}> */
    public static function wrongSteps(): array
    {
        return ['not from zero' => [[270000, 520000], [8, 20]], 'out of order' => [[0, 520000, 270000], [0, 8, 20]], 'a rate is missing' => [[0, 270000], [0, null]]];
    }

    public function test_a_new_percentage_begins_in_its_month_and_stays_once_it_is_used(): void
    {
        $employee = $this->employee([], 'stat-nssf-emp');
        $payhead = PayrollPayhead::where('category', 'stat-nssf-emp')->sole();
        $this->post(route('payroll.rates.rate'), ['payhead_id' => $payhead->id, 'percent' => 12, 'starts' => '2026-10'])->assertSessionHasNoErrors();

        $this->assertEquals(990000, $this->salary($employee)->net_pay);
        $october = $this->salary($employee, '2026-10');
        $this->assertEquals(968000, $october->net_pay);
        $this->assertDatabaseHas('payroll_salary_breakdowns', ['salary_id' => $october->id, 'payhead_name' => 'NSSF Employee (12%)']);
        $this->post(route('payroll.salary.approve', $october));
        $this->delete(route('payroll.rates.destroy', ['rate', $payhead->rates()->sole()->id]));
        $this->assertSame(1, $payhead->rates()->count());
    }

    public function test_the_payslip_has_a_qr_code_that_anybody_can_check(): void
    {
        $employee = $this->employee();
        $salary = $this->salary($employee);
        $code = Payslips::code($salary);
        $this->assertMatchesRegularExpression('/^[1-9]\d{15}$/', $code);
        $this->assertSame($code, Payslips::code($salary->fresh()));

        $html = view('payroll.payslip_pdf', Payslips::data($salary))->render();
        $this->assertStringContainsString(QrCode::picture(route('payslips.check', $code), isClear: true), $html);
        $this->assertStringNotContainsString(implode(' ', str_split($code, 4)), $html);
        $this->assertStringStartsWith('%PDF', Payslips::pdf($salary));
        $this->get(route('payroll.payslip', $salary))->assertOk()->assertSee('This year so far')->assertSee('QR code of this payslip');

        // A draft is no promise of anything yet.
        $this->get(route('payslips.check', $code))->assertOk()->assertSee('We do not know this payslip')->assertDontSee('Kileo');
        $this->post(route('payroll.salary.approve', $salary));
        auth()->logout();
        Tenant::clear();
        $this->get(route('payslips.check', $code))->assertOk()->assertSee('This payslip is true')->assertSee('Neema Kileo')->assertSee('1,100,000.00');
        $this->get(route('payslips.check', ['code' => '1234567890123456']))->assertOk()->assertSee('We do not know this payslip');
    }

    public function test_the_payslip_says_hours_rate_and_absence_in_two_languages_with_a_place_to_sign(): void
    {
        $employee = $this->employee(['nssf_no' => 'NS-77', 'weekly_hours' => 40, 'department' => 'Loans'], 'stat-emp-nssf');
        $this->takes('2026-09', ['employee_id' => $employee->id, 'kind' => 'Overtime', 'hours' => 4], ['employee_id' => $employee->id, 'kind' => 'Overtime at night', 'hours' => 2], ['employee_id' => $employee->id, 'kind' => 'Work on a rest day or holiday', 'hours' => 3])->assertSessionHasNoErrors();
        $salary = $this->salary($employee);
        $salary->forceFill(['working_days' => 22, 'lop_days' => 2, 'present_days' => 20])->save();

        $facts = array_column(Payslips::facts($salary->fresh(), 'en'), 1, 0);
        $this->assertSame('NS-77', $facts['NSSF number']);
        $this->assertSame('1,100,000.00', $facts['Basic salary']);
        $this->assertSame(number_format(1100000 / (PayrollExtra::WEEKS * 40), 2), $facts['Hourly rate']);
        $this->assertSame(['6', '3', '2', '100,000.00', '20 of 22'], [$facts['Overtime hours'], $facts['Rest day hours'], $facts['Days not paid'], $facts['Absent amount'], $facts['Days paid']]);
        $this->assertSame('Saa za ziada, saa 4', Payslips::say('Overtime, 4 hours', 'sw'));
        $this->assertSame('Mkopo wa HESLB', Payslips::say('HESLB loan', 'sw'));
        $this->assertSame('Trade union', Payslips::say('Trade union', 'sw'));

        $this->post(route('payroll.salary.approve', $salary));
        $english = ['Employee signature', 'For the employer', 'Total deductions', 'NSSF Employer', 'Scan to check it', 'Overtime, 4 hours'];
        $swahili = ['Sahihi ya mfanyakazi', 'Kwa niaba ya mwajiri', 'Jumla ya makato', 'NSSF ya mwajiri', 'Scan kuhakiki', 'Saa za ziada, saa 4', 'Septemba 2026'];
        foreach (['en' => [$english, $swahili], 'sw' => [$swahili, $english]] as $language => [$said, $unsaid]) {
            $this->get(route('payroll.payslip', [$salary, 'lang' => $language]))->assertOk()->assertSee([$this->director->name, ...$said])->assertDontSee($unsaid);
            $paper = view('payroll.payslip_pdf', Payslips::data($salary->fresh(), $language))->render();
            foreach ($said as $words) {
                $this->assertStringContainsString($words, $paper);
            }
            foreach ($unsaid as $words) {
                $this->assertStringNotContainsString($words, $paper);
            }
        }
        $this->get(route('payroll.payslip', $salary))->assertOk()->assertSee($english);
        $this->post(route('hr.setup.update'), ['week' => 5, 'sector' => 'micro', 'heslb_day' => 15, 'slip_language' => 'sw'])->assertSessionHasNoErrors();
        $this->get(route('payroll.payslip', $salary))->assertOk()->assertSee($swahili);
        $this->get(route('payroll.slips', ['month' => '2026-09', 'lang' => 'sw']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertSame(1, preg_match_all('~/Type /Page\b(?!s)~', Payslips::pdf($salary->fresh())));
    }

    public function test_the_payslip_is_sent_once_by_email_without_keeping_the_amount(): void
    {
        $employee = $this->employee(['email' => 'neema@example.com']);
        $salary = $this->paid($employee);
        $this->assertNotNull($salary->slip_due_at);

        app(Payslips::class)->sendDue();
        app(Payslips::class)->sendDue();
        Mail::assertSent(PlainMessage::class, 1);
        $this->assertSame('Email', $salary->refresh()->slip_way);
        $log = NotificationLog::where('recipient', 'neema@example.com')->sole();
        $this->assertStringNotContainsString('1,100,000', $log->content.$log->subject);
        $this->assertDatabaseCount('mail_files', 0);

        // Asked again by hand, it leaves again.
        $this->post(route('payroll.slips.send'), ['month' => '2026-09', 'salary_id' => $salary->id])->assertSessionHas('success');
        app(Payslips::class)->sendDue();
        Mail::assertSent(PlainMessage::class, 2);
    }

    public function test_the_payslip_goes_by_sms_only_when_the_office_wants_it(): void
    {
        $sent = new \ArrayObject;
        $this->app->instance(SmsService::class, new class($sent) extends SmsService
        {
            public function __construct(private readonly \ArrayObject $sent) {}

            public function send(string $phone, string $message, ?int $institutionId = null, mixed $about = null, ?string $kept = null): NotificationLog
            {
                $this->sent->append([$phone, $message, $kept]);

                return new NotificationLog(['status' => 'Sent']);
            }
        });
        $employee = $this->employee(['phone' => '0712345678']);
        $this->assertNull($this->paid($employee, '2026-08')->slip_due_at);

        $this->post(route('hr.setup.update'), ['week' => 5, 'sector' => 'micro', 'heslb_day' => 15, 'advance_times' => 3, 'advance_part' => 50, 'rest_minutes' => 60, 'slip_sms' => 1])->assertSessionHasNoErrors();
        $salary = $this->paid($employee);
        app(Payslips::class)->sendDue();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('TZS 1,100,000', $sent[0][1]);
        $this->assertStringContainsString($salary->refresh()->slip_code, $sent[0][1]);
        $this->assertStringNotContainsString('1,100,000', $sent[0][2]);
        $this->assertSame('SMS', $salary->slip_way);
    }

    public function test_a_payment_taken_back_before_sending_sends_nothing(): void
    {
        $salary = $this->paid($this->employee(['email' => 'neema@example.com']));
        $this->post(route('payroll.salary.unpay', $salary), ['reason' => 'Came back'])->assertSessionHasNoErrors();
        app(Payslips::class)->sendDue();
        Mail::assertNothingSent();
    }

    public function test_payslips_of_a_month_come_in_one_file(): void
    {
        $this->paid($this->employee());
        $this->paid($this->employee(['first_name' => 'Juma', 'email' => 'juma@example.com']));
        $this->assertStringStartsWith('%PDF', $this->get(route('payroll.slips', ['month' => '2026-09']))->assertOk()->getContent());
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('Print for 1 without email');
        $this->get(route('payroll.slips', ['month' => '2026-07']))->assertRedirect();
    }

    public function test_overtime_is_found_in_the_attendance(): void
    {
        $employee = $this->employee();
        // Ten hours with a break of one: nine, as ordinary as the day allows.
        $this->worked($employee, '2026-09-07', '08:00', '18:00');
        $this->worked($employee, '2026-09-08', '08:00', '20:00');
        $this->worked($employee, '2026-09-09', '08:00', '22:00');
        $this->worked($employee, '2026-09-12', '08:00', '12:00');
        Holiday::create(['institution_id' => $this->institution->id, 'name' => 'Day off', 'starts_on' => '2026-09-10', 'ends_on' => '2026-09-10']);
        $this->worked($employee, '2026-09-10', '08:00', '11:00');

        $rows = $this->get(route('payroll.extras.attendance', ['month' => '2026-09']))->assertOk()->viewData('rows')->mapWithKeys(fn (array $row) => [$row['kind'] => $row['hours']]);
        $this->assertEquals(['Overtime' => 4, 'Overtime at night' => 2, 'Work on a rest day or holiday' => 7], $rows->all());

        $this->takes('2026-09', ['employee_id' => $employee->id, 'kind' => 'Overtime', 'hours' => 4])->assertSessionHasNoErrors();
        $this->assertEquals(PayrollExtra::price($employee, '2026-09', 'Overtime', 4), PayrollExtra::sole()->amount);
        $left = $this->get(route('payroll.extras.attendance', ['month' => '2026-09']))->viewData('rows')->pluck('kind');
        $this->assertNotContains('Overtime', $left);
    }

    /** @param  array<string, mixed>  ...$rows */
    private function takes(string $month, array ...$rows)
    {
        return $this->post(route('payroll.extras.many'), ['payroll_month' => $month, 'rows' => array_map(json_encode(...), $rows)]);
    }

    public function test_amounts_are_read_from_a_file_and_saved_after_a_look(): void
    {
        $neema = $this->employee(['emp_no' => 'KF-1']);
        $this->employee(['emp_no' => 'KF-2', 'first_name' => 'Juma']);
        $csv = "emp_no,kind,hours,amount,note\nKF-1,Overtime,4,,\nkf-2,bonus,,\"50,000\",Good work\nKF-9,Bonus,,1000,\nKF-1,Bonus,,,\nKF-1,Deduction for overpayment or loss,,1000,\n";
        $this->followingRedirects()->post(route('payroll.extras.read'), ['month' => '2026-09', 'file' => UploadedFile::fake()->createWithContent('a.csv', $csv)])
            ->assertOk()->assertSee('Nobody with the number KF-9')->assertSee('Write the amount in TZS')->assertSee('Write the cause')
            ->assertViewHas('rows', fn ($rows) => $rows->whereNull('problem')->count() === 2);
        $this->assertDatabaseCount('payroll_extras', 0);

        $this->takes('2026-09', ['employee_id' => $neema->id, 'kind' => 'Bonus', 'amount' => 50000])->assertRedirect();
        $this->assertDatabaseHas('payroll_extras', ['employee_id' => $neema->id, 'kind' => 'Bonus', 'amount' => 50000]);
        $this->get(route('payroll.extras.file'))->assertRedirect(route('payroll.index'));
        $this->post(route('payroll.extras.many'), ['payroll_month' => '2026-09'])->assertSessionHasErrors('rows');
        $this->assertStringContainsString('KF-1', $this->get(route('payroll.extras.example', ['month' => '2026-09']))->assertOk()->streamedContent());
    }

    public function test_one_wrong_line_saves_none(): void
    {
        $employee = $this->employee();
        $this->takes('2026-09', ['employee_id' => $employee->id, 'kind' => 'Bonus', 'amount' => 50000], ['employee_id' => $employee->id, 'kind' => 'Overtime', 'hours' => 80])->assertSessionHasErrors();
        $this->assertDatabaseCount('payroll_extras', 0);
    }

    public function test_warnings_before_approval(): void
    {
        $low = $this->employee(['bank_account_no' => '0150 111', 'bank_name' => 'CRDB Bank']);
        $this->employee(['first_name' => 'Juma', 'bank_account_no' => '0150111', 'bank_name' => 'CRDB Bank']);
        $this->salary($low, '2026-08');
        PayrollExtra::create(['institution_id' => $this->institution->id, 'employee_id' => $low->id, 'payroll_month' => '2026-09', 'kind' => 'Pay given too much before', 'amount' => 900000]);
        $this->salary($low);

        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertSee('Same bank account as Juma Kileo')->assertSee('Takes home only TZS 200,000 of TZS 1,100,000')
            ->assertSee('Older salaries are still drafts')->assertSee('August 2026 (2)');
    }

    /** @return array<string, array{array<string, mixed>, float}> */
    public static function raises(): array
    {
        return ['percent, rounded up' => [['how' => 'percent', 'value' => 10, 'round' => 1000], 551000], 'amount' => [['how' => 'amount', 'value' => 25000, 'round' => 1], 525500], 'lowest' => [['how' => 'lowest', 'round' => 1], 699000]];
    }

    /** @param  array<string, mixed>  $how */
    #[DataProvider('raises')]
    public function test_many_people_get_a_raise_at_once(array $how, float $expected): void
    {
        $one = $this->employee(['basic_salary' => 500500, 'department' => 'Loans']);
        $other = $this->employee(['basic_salary' => 500500, 'department' => 'Savings']);
        $sent = [...$how, 'from' => '2026-10-01', 'department' => 'Loans'];
        $this->get(route('hr.raise', $sent))->assertOk()->assertViewHas('rows', fn ($rows) => $rows->count() === 1 && $rows[0]['new'] === $expected);

        $this->post(route('hr.raise.store'), [...$sent, 'employees' => [$one->id], 'reason' => 'Yearly'])->assertSessionHasNoErrors();
        $this->assertEquals($expected, $this->salary($one, '2026-10')->gross_pay);
        $this->assertEquals(500500, $this->salary($one)->gross_pay);
        $this->assertEquals(500500, $this->salary($other, '2026-10')->gross_pay);
        $this->assertTrue(AuditLog::where('summary', 'like', '%Yearly%')->exists());
    }

    public function test_the_staff_file_says_how_each_amount_is_worked_out(): void
    {
        $employee = $this->employee(['basic_salary' => 550000], 'stat-paye', 'stat-nssf-emp', 'stat-emp-wcf');
        foreach ([route('hr.staff.show', $employee), route('payroll.pay_structure', $employee)] as $page) {
            $this->get($page)->assertOk()->assertSee('By the tax steps')->assertSee('10% of the pay')->assertSee('0.5% of the pay')->assertSee('Paid by the employer')->assertDontSee('By its rule');
        }
        $this->get(route('hr.staff.show', $employee))->assertSee('Below the lowest pay, TZS 699,000')->assertDontSee('&lt;span', false);
    }

    public function test_a_raise_that_began_earlier_pays_what_was_missed(): void
    {
        $employee = $this->employee();
        $this->paid($employee, '2026-08');
        $this->post(route('hr.raise.store'), ['how' => 'amount', 'value' => 100000, 'round' => 1, 'from' => '2026-08-01', 'employees' => [$employee->id], 'reason' => 'Late'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('payroll_extras', ['employee_id' => $employee->id, 'kind' => 'Salary arrears', 'amount' => 100000]);
    }

    public function test_the_cost_of_a_department_holds_what_the_employer_adds(): void
    {
        $branch = Branch::first();
        $employee = $this->employee(['department' => 'Loans', 'branch_id' => $branch?->id], 'stat-emp-nssf');
        $this->post(route('payroll.salary.approve', $this->salary($employee)));
        $this->get(route('payroll.reports', ['cost', 'month' => '2026-09']))->assertOk()->assertSee('Loans')->assertSee('1,210,000');
    }

    public function test_another_institution_reaches_nothing_of_it(): void
    {
        $employee = $this->employee();
        $salary = $this->paid($employee);
        $other = $this->createInstitution('OTH');
        Tenant::clear();
        $this->actingAs($this->createStaff($other, 'Director'));

        $this->takes('2026-10', ['employee_id' => $employee->id, 'kind' => 'Bonus', 'amount' => 50000])->assertNotFound();
        $this->post(route('hr.raise.store'), ['how' => 'percent', 'value' => 10, 'round' => 1, 'from' => '2026-10-01', 'employees' => [$employee->id], 'reason' => 'X'])->assertSessionHasErrors('employees');
        $this->post(route('payroll.slips.send'), ['month' => '2026-09', 'salary_id' => $salary->id])->assertSessionHas('error');
        $this->get(route('payroll.slips', ['month' => '2026-09']))->assertRedirect();
        $this->get(route('payroll.index', ['month' => '2026-09']))->assertOk()->assertDontSee('Neema');
    }
}
