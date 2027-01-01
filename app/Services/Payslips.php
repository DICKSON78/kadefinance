<?php

namespace App\Services;

use App\Models\PayrollExtra;
use App\Models\PayrollSalary;
use App\Support\MoneyPlaces;
use App\Support\PayRules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** The written statement that goes with every salary (Cap. 366, s. 27(2)): its paper, the code on it, and how it reaches the employee. */
class Payslips
{
    /** Each email carries a PDF, so only so many leave at a time. */
    private const AT_ONCE = 20;

    /** What the QR code leads to. Chosen by chance, so that nobody finds the payslip of another by counting on. */
    public static function code(PayrollSalary $salary): string
    {
        if ($salary->slip_code === null) {
            do {
                $code = random_int(1, 9).implode('', array_map(fn () => random_int(0, 9), range(1, 15)));
            } while (PayrollSalary::withoutGlobalScopes()->where('slip_code', $code)->exists());
            // Two people may open a new payslip at once; the first number stays.
            PayrollSalary::withoutGlobalScopes()->whereKey($salary->id)->whereNull('slip_code')->toBase()->update(['slip_code' => $code]);
            $salary->slip_code = PayrollSalary::withoutGlobalScopes()->whereKey($salary->id)->value('slip_code');
            $salary->syncOriginalAttribute('slip_code');
        }

        return $salary->slip_code;
    }

    /** A payslip speaks one language, chosen when it is opened or printed. */
    public const LANGUAGES = ['en' => 'English', 'sw' => 'Kiswahili'];

    /** Everything a payslip says, in Swahili. A payhead the office named itself keeps its one name. */
    private const SWAHILI = [
        'Basic Salary' => 'Mshahara wa msingi', 'PAYE – Income Tax' => 'Kodi ya mapato (PAYE)', 'NSSF Employee' => 'NSSF ya mfanyakazi', 'NSSF Employer' => 'NSSF ya mwajiri',
        'SDL Employer' => 'Tozo ya ujuzi (SDL)', 'WCF Employer' => 'Mfuko wa fidia (WCF)', 'Salary advance' => 'Mshahara wa awali',
        'Overtime' => 'Saa za ziada', 'Overtime at night' => 'Saa za ziada usiku', 'Work on a rest day or holiday' => 'Kazi ya mapumziko au sikukuu', 'Night work allowance' => 'Posho ya usiku',
        'Bonus' => 'Bonasi', 'Commission' => 'Kamisheni', 'Allowance' => 'Posho', 'Leave travel allowance' => 'Nauli ya likizo', 'Salary arrears' => 'Malimbikizo ya mshahara', 'Refund of expenses' => 'Marejesho ya gharama',
        'Deduction for overpayment or loss' => 'Makato ya malipo ya ziada au hasara', 'Pay given too much before' => 'Mshahara uliozidi awali', 'House' => 'Nyumba', 'Car' => 'Gari', 'Loan at a low rate' => 'Mkopo wa riba ndogo',
        'Payslip' => 'Hati ya mshahara', 'Payroll' => 'Namba ya malipo', 'Draft' => 'Rasimu', 'Approved' => 'Imeidhinishwa', 'Paid' => 'Imelipwa', 'Cancelled' => 'Imefutwa',
        'Employee' => 'Jina', 'Employee ID' => 'Namba ya kazi', 'Position' => 'Cheo', 'Department' => 'Idara', 'Paid to' => 'Inalipwa kwa', 'NSSF number' => 'Namba ya NSSF', 'TIN' => 'Namba ya mlipakodi',
        'Basic salary' => 'Mshahara wa msingi', 'Hourly rate' => 'Kiwango kwa saa', 'Paid on' => 'Tarehe ya malipo', 'Days paid' => 'Siku zilizolipwa', 'Days not paid' => 'Siku zisizolipwa',
        'Absent amount' => 'Makato ya utoro', 'Overtime hours' => 'Saa za ziada', 'Rest day hours' => 'Saa za sikukuu', 'Not paid yet' => 'Bado haijalipwa', 'Bank' => 'Benki', 'Cash' => 'Taslimu', 'Cash in hand' => 'Taslimu mkononi', 'Mobile Money' => 'Simu',
        'Earnings' => 'Mapato', 'Deductions' => 'Makato', 'None' => 'Hakuna', 'Total earnings' => 'Jumla ya mapato', 'Total deductions' => 'Jumla ya makato', 'Net pay' => 'Malipo halisi', 'Gross pay' => 'Jumla ya mapato',
        'Paid by the employer, not taken from pay' => 'Analipa mwajiri, haikatwi kwenye mshahara', 'Taxed with the pay, not paid in money' => 'Inatozwa kodi, hailipwi kwa fedha', 'This year so far' => 'Mwaka huu hadi sasa', 'to' => 'hadi', 'of' => 'kati ya',
        'Employee signature' => 'Sahihi ya mfanyakazi', 'Date' => 'Tarehe', 'For the employer' => 'Kwa niaba ya mwajiri', 'Prepared by' => 'Imeandaliwa na', 'Checked by' => 'Imekaguliwa na', 'Approved by' => 'Imeidhinishwa na',
        'Scan to check it' => 'Scan kuhakiki',
    ];

    public static function say(string $words, string $language): string
    {
        if ($language !== 'sw') {
            return $words;
        }
        if (preg_match('/^(.+), ([\d.]+) hours$/', $words, $found)) {
            return self::say($found[1], $language).", saa {$found[2]}";
        }
        if (preg_match('/^(.+?)(\s*\([\d.]+%\))$/', $words, $found)) {
            return self::say($found[1], $language).$found[2];
        }

        return self::SWAHILI[$words] ?? (string) preg_replace('/^(.+) loan$/', 'Mkopo wa $1', $words);
    }

    /** What was asked for, or what the office writes its payslips in. */
    public static function language(?string $asked = null): string
    {
        return isset(self::LANGUAGES[$asked]) ? $asked : PayRules::settings(Tenant::currentId())['slip_language'];
    }

    /** @return list<array{string, string}> Who is paid, for what work and where to. */
    public static function facts(PayrollSalary $salary, string $language): array
    {
        $person = $salary->employee;
        $say = fn (string $words): string => self::say($words, $language);
        $money = fn (float $amount): string => number_format($amount, 2);
        $basic = (float) $salary->basic_salary;
        $hours = fn (array $kinds): float => (float) $salary->breakdowns->where('type', 'Earning')->sum(fn ($line): float => preg_match('/^(.+), ([\d.]+) hours$/', $line->payhead_name, $found) && in_array($found[1], $kinds, true) ? (float) $found[2] : 0.0);
        $lost = $salary->working_days > 0 ? $basic * $salary->lop_days / $salary->working_days : 0.0;

        return array_map(fn (array $one): array => [$say($one[0]), filled($one[1]) ? (string) $one[1] : '—'], [
            ['Employee', $person->full_name],
            ['Employee ID', $person->emp_no],
            ['Position', $person->designation],
            ['Department', $person->department],
            ['Paid to', $say($person->payPlace())],
            ['NSSF number', $person->nssf_no],
            ['TIN', $person->tin],
            ['Basic salary', $money($basic)],
            ['Hourly rate', $money($basic / (PayrollExtra::WEEKS * ($person->weekly_hours ?: 45)))],
            ['Paid on', $salary->payment_date ? CarbonImmutable::parse($salary->payment_date)->locale($language)->translatedFormat('d M Y').', '.$say(str_replace('_', ' ', (string) $salary->payment_mode)) : $say('Not paid yet')],
            ['Days paid', (float) $salary->present_days.' '.$say('of').' '.(float) $salary->working_days],
            ['Days not paid', (string) (float) $salary->lop_days],
            ['Absent amount', $money($lost)],
            ['Overtime hours', (string) $hours(['Overtime', 'Overtime at night'])],
            ['Rest day hours', (string) $hours(['Work on a rest day or holiday'])],
        ]);
    }

    /** @return array<string, mixed> What the view of a payslip needs. */
    public static function data(PayrollSalary $salary, ?string $language = null): array
    {
        $salary->loadMissing(['employee', 'breakdowns.payhead', 'run', 'approver']);
        $language = self::language($language);
        $month = CarbonImmutable::parse($salary->payroll_month.'-01')->locale($language);
        $say = fn (string $words): string => self::say($words, $language);

        return [
            'salary' => $salary, 'institution' => Tenant::institution(), 'signing' => app(Signings::class)->ofSalary($salary), 'language' => $language, 'say' => $say,
            'month' => $month->translatedFormat('F Y'), 'span' => $month->startOfYear()->translatedFormat('M').' '.$say('to').' '.$month->translatedFormat('M Y'),
            'check' => route('payslips.check', self::code($salary)), 'sofar' => collect(self::yearSoFar($salary))->mapWithKeys(fn (float $amount, string $name) => [$say($name) => $amount])->all(), 'facts' => self::facts($salary, $language),
        ];
    }

    public static function pdf(PayrollSalary $salary, ?string $language = null): string
    {
        return PdfPaper::render('payroll.payslip_pdf', [...self::data($salary, $language), 'paper' => self::paper()], 'landscape', 'A5');
    }

    /** Waves, rosettes and tiny words like those of a banknote, in the colours of the system. */
    private static function paper(): string
    {
        return 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(resource_path('papers/payslip.jpg')));
    }

    public static function name(PayrollSalary $salary): string
    {
        return 'Payslip_'.$salary->employee->emp_no.'_'.$salary->payroll_month.'.pdf';
    }

    /**
     * Every payslip of a month in one file, one on each page, for those who get theirs on paper.
     *
     * @param  Collection<int, PayrollSalary>  $salaries
     */
    public static function together(Collection $salaries, ?string $language = null): string
    {
        return PdfPaper::render('payroll.payslips_pdf', ['paper' => self::paper(), 'papers' => $salaries->map(fn (PayrollSalary $salary) => view('payroll.payslip_pdf', self::data($salary, $language))->render())->values()], 'landscape', 'A5');
    }

    /** @return array<string, float> Gross pay, PAYE, NSSF and net pay of the year up to this month. */
    private static function yearSoFar(PayrollSalary $salary): array
    {
        $until = PayrollSalary::where('employee_id', $salary->employee_id)->whereBetween('payroll_month', [substr($salary->payroll_month, 0, 4).'-01', $salary->payroll_month])
            ->where(fn ($query) => $query->whereIn('status', ['Approved', 'Paid'])->orWhere('id', $salary->id))->with('breakdowns.payhead')->get();
        $of = fn (string $category): float => (float) $until->sum(fn (PayrollSalary $one) => $one->breakdowns->filter(fn ($line) => $line->payhead?->category === $category)->sum('amount'));

        return ['Gross pay' => (float) $until->sum('gross_pay'), 'PAYE' => $of('stat-paye'), 'NSSF' => $of('stat-nssf-emp'), 'Net pay' => (float) $until->sum('net_pay')];
    }

    /** Neither an email, a phone message nor a login brings the payslip to this person, so it is printed. */
    public static function onPaper(PayrollSalary $salary): bool
    {
        return $salary->slip_sent_at === null && $salary->slip_due_at === null && ! $salary->employee->user?->is_active;
    }

    /** The money left: whoever signs in sees it at once, and the payslip waits for the next round of sending. */
    public function paid(PayrollSalary $salary): void
    {
        $rules = PayRules::settings($salary->institution_id);
        $employee = $salary->employee;
        if (($rules['slip_email'] && filled($employee->email)) || ($rules['slip_sms'] && MoneyPlaces::phone($employee->phone) !== null)) {
            $salary->update(['slip_due_at' => now(), 'slip_sent_at' => null, 'slip_way' => null]);
        }
        app(Alerts::class)->salaryPaid($salary);
    }

    /** Runs every minute. */
    public function sendDue(): int
    {
        $due = PayrollSalary::withoutGlobalScopes()->whereNotNull('slip_due_at')->where('slip_due_at', '<=', now())->where('status', 'Paid')->oldest('slip_due_at')->limit(self::AT_ONCE)->get();

        return $due->filter(fn (PayrollSalary $salary) => Tenant::runAs($salary->institution_id, fn () => $this->send($salary)))->count();
    }

    public function send(PayrollSalary $salary): bool
    {
        // Taken out of the waiting first: a message that fails half way is never sent twice by itself.
        if (PayrollSalary::whereKey($salary->id)->whereNotNull('slip_due_at')->toBase()->update(['slip_due_at' => null]) === 0) {
            return false;
        }
        $salary->refresh()->load('employee');
        $employee = $salary->employee;
        $rules = PayRules::settings($salary->institution_id);
        $office = (string) Tenant::institution()?->name;
        $month = CarbonImmutable::parse($salary->payroll_month.'-01')->locale('sw')->translatedFormat('F Y');
        $amount = number_format((float) $salary->net_pay);
        $ways = [];

        if ($rules['slip_email'] && filled($employee->email)) {
            $text = "Habari {$employee->first_name},\n\nMshahara wako wa {$month} umelipwa: TZS {$amount}, kwa ".(['Bank' => 'benki', 'Cash' => 'fedha taslimu', 'Mobile Money' => 'simu'][$salary->payment_mode] ?? 'benki').".\n\nPayslip yako imeambatanishwa. Ukiona jambo lisilo sawa, wasiliana na ofisi.\n\n{$office}";
            app(Messenger::class)->email($employee->email, "Payslip ya {$month}", $text, $salary->institution_id, $salary, [self::name($salary) => self::pdf($salary)], ['kept' => "Payslip ya {$salary->payroll_month}"]) && $ways[] = 'Email';
        }
        if ($rules['slip_sms'] && ($phone = MoneyPlaces::phone($employee->phone)) !== null) {
            $text = Str::ascii("Habari {$employee->first_name}, mshahara wako wa {$month} umelipwa: TZS {$amount}. Payslip namba ".self::code($salary).". {$office}");
            app(SmsService::class)->send($phone, $text, $salary->institution_id, $salary, "Payslip ya {$salary->payroll_month}")->status === 'Sent' && $ways[] = 'SMS';
        }
        $salary->update(['slip_sent_at' => $ways === [] ? null : now(), 'slip_way' => $ways === [] ? 'Failed' : implode(', ', $ways)]);

        return $ways !== [];
    }
}
