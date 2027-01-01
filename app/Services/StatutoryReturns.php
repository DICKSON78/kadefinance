<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\PayrollPayhead;
use App\Models\PayrollSalary;
use App\Models\StatutoryPayment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** What the approved salaries of a month owe the tax authority and the funds, what was handed over, and the lists they ask for. */
class StatutoryReturns
{
    /** Payhead category => what the payslip calls it. */
    public const CATEGORIES = [
        'stat-paye' => 'PAYE', 'stat-nssf-emp' => 'NSSF employee', 'stat-emp-nssf' => 'NSSF employer', 'stat-emp-sdl' => 'SDL', 'stat-emp-wcf' => 'WCF', 'heslb' => 'HESLB', 'lender' => 'Other lenders',
    ];

    /** Who each contribution is paid to. */
    public const BODIES = [
        'tra' => ['PAYE and SDL to TRA', ['stat-paye', 'stat-emp-sdl']],
        'nssf' => ['NSSF, both shares', ['stat-nssf-emp', 'stat-emp-nssf']],
        'wcf' => ['WCF', ['stat-emp-wcf']],
        'heslb' => ['HESLB loans', ['heslb']],
        'lenders' => ['Other lenders', ['lender']],
    ];

    public function __construct(private readonly JournalPoster $journals) {}

    /** @return Collection<int, PayrollSalary> */
    public function salaries(string $month): Collection
    {
        return PayrollSalary::where('payroll_month', $month)->whereIn('status', ['Approved', 'Paid'])->with(['employee', 'breakdowns.payhead', 'breakdowns.staffLoan'])->get()
            ->sortBy(fn (PayrollSalary $salary) => $salary->employee?->full_name)->values()->toBase();
    }

    /**
     * @param  Collection<int, PayrollSalary>  $salaries
     * @return Collection<string, float> Category => amount.
     */
    public function amounts(Collection $salaries): Collection
    {
        return $salaries->flatMap(fn (PayrollSalary $salary) => $salary->breakdowns)->filter(fn ($line) => $line->dueTo() !== null)
            ->groupBy(fn ($line) => $line->dueTo())->map(fn (Collection $lines) => round((float) $lines->sum('amount'), 2));
    }

    /** @return array<string, float> What is still to be handed over, by contribution. */
    public function due(string $month): array
    {
        $owed = $this->amounts($this->salaries($month));
        $paid = StatutoryPayment::standing()->where('payroll_month', $month)->get()->pluck('amounts');

        return collect(self::CATEGORIES)->map(fn ($label, string $category) => round($owed->get($category, 0) - $paid->sum(fn (array $amounts) => $amounts[$category] ?? 0), 2))->all();
    }

    /** @param  array{month: string, body: string, paid_on: string, payment_method: string, reference_no: ?string}  $data */
    public function pay(int $institutionId, array $data, int $userId): float
    {
        return DB::transaction(function () use ($institutionId, $data, $userId): float {
            // Two people paying at once must not hand over the same money twice.
            Institution::whereKey($institutionId)->lockForUpdate()->first();
            $amounts = array_filter(array_intersect_key($this->due($data['month']), array_flip(self::BODIES[$data['body']][1])), fn (float $left) => $left > 0);
            if ($amounts === []) {
                return 0;
            }
            $reference = mb_strtoupper(trim((string) ($data['reference_no'] ?? ''))) ?: null;
            if ($reference && $known = StatutoryPayment::standing()->where('reference_no', $reference)->first()) {
                throw ValidationException::withMessages(['reference_no' => "{$reference} is already on ".self::BODIES[$known->body][0].' for '.$known->payroll_month.'.']);
            }

            $payment = StatutoryPayment::create([
                'institution_id' => $institutionId, 'payroll_month' => $data['month'], 'body' => $data['body'], 'amounts' => $amounts, 'amount' => round(array_sum($amounts), 2),
                'paid_on' => $data['paid_on'], 'payment_method' => $data['payment_method'], 'reference_no' => $reference, 'created_by' => $userId,
            ]);
            $this->journals->post($this->journals->statutoryPayment($payment, PayrollPayhead::whereIn('category', array_keys($amounts))->get()->keyBy('category')));
            AuditLog::record('PAY', $payment, $payment->reference_no, self::BODIES[$data['body']][0].' for '.$data['month'].', TZS '.number_format($payment->amount));

            return $payment->amount;
        });
    }

    public function reverse(StatutoryPayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId): void {
            $payment = StatutoryPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->reversed_at !== null) {
                throw new \DomainException('This payment was already reversed.');
            }
            $this->journals->undo('statutory_payment', $payment->id, $reason, $userId);
            $payment->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $payment, $payment->reference_no, 'Reversed '.self::BODIES[$payment->body][0].' for '.$payment->payroll_month.', TZS '.number_format($payment->amount).': '.$reason);
        });
    }

    /**
     * The list that goes with a payment, one line for each employee. These are the facts each body asks for; its own form may put them in another order.
     *
     * @return list<list<mixed>>
     */
    public function file(string $body, string $month): array
    {
        $salaries = $this->salaries($month);
        $of = fn (PayrollSalary $salary, string $category): float => (float) $this->amounts(collect([$salary]))->get($category, 0);
        $nida = fn (PayrollSalary $salary): string => $salary->employee->id_type === 'NIDA' ? (string) $salary->employee->id_number : '';
        // What a percentage was counted on is found back from the amount and its rate.
        $base = function (PayrollSalary $salary, string $category): float {
            $line = $salary->breakdowns->first(fn ($line) => $line->payhead?->category === $category);

            $percent = $line?->payhead->is_percentage ? $line->payhead->percentIn($salary->payroll_month) : 0;

            return $percent > 0 ? round($line->amount * 100 / $percent, 2) : 0.0;
        };
        $name = fn (PayrollSalary $salary): array => [$salary->employee->first_name, $salary->employee->middle_name, $salary->employee->last_name];

        [$head, $rows] = match ($body) {
            'tra' => [
                ['TIN', 'NIDA number', 'First name', 'Middle name', 'Last name', 'Lives in Tanzania', 'Employment', 'Basic salary', 'Allowances and other pay', 'Benefits in kind', 'Gross pay', 'Pension contribution', 'Taxable pay', 'PAYE', 'SDL'],
                $salaries->map(function (PayrollSalary $salary) use ($of, $nida, $name): array {
                    $basic = (float) $salary->breakdowns->where('type', 'Earning')->where('payhead_name', 'Basic Salary')->sum('amount');

                    return [$salary->employee->tin, $nida($salary), ...$name($salary), $salary->employee->is_resident ? 'Yes' : 'No', $salary->employee->is_secondary ? 'Secondary' : 'Primary',
                        $basic, round($salary->gross_pay - $basic, 2), (float) $salary->benefits, (float) $salary->gross_pay, $of($salary, 'stat-nssf-emp'), (float) $salary->taxable_pay, $of($salary, 'stat-paye'), $of($salary, 'stat-emp-sdl')];
                }),
            ],
            'nssf' => [
                ['NSSF number', 'NIDA number', 'First name', 'Middle name', 'Last name', 'Wage counted', 'Employee', 'Employer', 'Total'],
                $salaries->map(fn (PayrollSalary $salary) => [$salary->employee->nssf_no, $nida($salary), ...$name($salary), $base($salary, 'stat-nssf-emp') ?: $base($salary, 'stat-emp-nssf'), $of($salary, 'stat-nssf-emp'), $of($salary, 'stat-emp-nssf'), $of($salary, 'stat-nssf-emp') + $of($salary, 'stat-emp-nssf')]),
            ],
            'wcf' => [
                ['NIDA number', 'First name', 'Middle name', 'Last name', 'Gender', 'Date of birth', 'Job', 'Contract', 'Basic salary', 'Gross pay', 'Pay counted', 'WCF'],
                $salaries->map(fn (PayrollSalary $salary) => [$nida($salary), ...$name($salary), $salary->employee->gender, $salary->employee->dob?->toDateString(), $salary->employee->designation, $salary->employee->employment_type, (float) $salary->basic_salary, (float) $salary->gross_pay, $base($salary, 'stat-emp-wcf'), $of($salary, 'stat-emp-wcf')]),
            ],
            default => [
                [$body === 'heslb' ? 'Loan index number' : 'Reference number', 'Lender', 'NIDA number', 'First name', 'Middle name', 'Last name', 'Employee number', 'Basic salary', 'Kept back', 'Still owed'],
                $salaries->flatMap(fn (PayrollSalary $salary) => $salary->breakdowns->filter(fn ($line) => $line->dueTo() === ($body === 'heslb' ? 'heslb' : 'lender'))
                    ->map(fn ($line) => [$line->staffLoan->reference_no, $line->staffLoan->lender, $nida($salary), ...$name($salary), $salary->employee->emp_no, (float) $salary->basic_salary, (float) $line->amount, $line->staffLoan->balance()])),
            ],
        };
        $sums = ['Basic salary', 'Allowances and other pay', 'Benefits in kind', 'Gross pay', 'Pension contribution', 'Taxable pay', 'PAYE', 'SDL', 'Wage counted', 'Employee', 'Employer', 'Total', 'Pay counted', 'WCF', 'Kept back'];
        $rows = $body === 'tra' ? $rows : $rows->reject(fn (array $row) => collect($head)->every(fn (string $column, int $at) => ! in_array($column, ['PAYE', 'SDL', 'Total', 'WCF', 'Kept back'], true) || (float) $row[$at] === 0.0))->values();

        return [$head, ...$rows->all(), array_map(fn (string $column, int $at) => $at === 0 ? 'Total' : (in_array($column, $sums, true) ? round($rows->sum($at), 2) : ''), $head, array_keys($head))];
    }

    /**
     * The year of one employee, month by month.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function year(int $employeeId, int $year): Collection
    {
        return PayrollSalary::where('employee_id', $employeeId)->whereBetween('payroll_month', ["{$year}-01", "{$year}-12"])->whereIn('status', ['Approved', 'Paid'])->with(['breakdowns.payhead', 'breakdowns.staffLoan'])->orderBy('payroll_month')->get()->toBase()
            ->map(function (PayrollSalary $salary): array {
                $to = $this->amounts(collect([$salary]));

                return ['month' => $salary->payroll_month, 'gross' => (float) $salary->gross_pay, 'benefits' => (float) $salary->benefits, 'pension' => $to->get('stat-nssf-emp', 0.0), 'taxable' => (float) $salary->taxable_pay, 'paye' => $to->get('stat-paye', 0.0), 'heslb' => $to->get('heslb', 0.0), 'net' => (float) $salary->net_pay, 'pension_employer' => $to->get('stat-emp-nssf', 0.0)];
            });
    }
}
