<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PayeBand;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use App\Models\StaffAdvance;
use App\Models\StaffBenefit;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Support\AppSetup;
use App\Support\PayDays;
use App\Support\PayRules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Works out the salaries of a month. A draft can be worked out again at any time; an approved salary never changes. */
class Payroll
{
    /** Creates a draft for everyone who worked in the month and has none yet. */
    public function run(string $month): int
    {
        return DB::transaction(function () use ($month): int {
            // A cancelled draft was never posted, so running the month again replaces it.
            PayrollSalary::where('payroll_month', $month)->where('status', 'Cancelled')->get()->each->delete();

            $done = PayrollSalary::where('payroll_month', $month)->pluck('employee_id');
            $employees = $this->employees($month)->whereNotIn('id', $done);
            if ($employees->isEmpty()) {
                return 0;
            }

            $run = PayrollRun::create([
                'run_no' => 'PAY-'.str_replace('-', '', $month).'-'.str_pad((PayrollRun::withoutGlobalScopes()->max('id') ?? 0) + 1, 3, '0', STR_PAD_LEFT),
                'payroll_month' => $month, 'status' => 'Completed', 'processed_by' => Auth::id(), 'processed_at' => now(),
            ]);
            foreach ($employees as $employee) {
                $this->fill(new PayrollSalary(['employee_id' => $employee->id, 'payroll_month' => $month, 'payroll_run_id' => $run->id, 'status' => 'Draft']), $employee);
            }
            $this->totalUp($run);

            return $employees->count();
        });
    }

    /** @return Collection<int, PayrollEmployee> Everyone who worked at least part of the month. */
    public function employees(string $month): Collection
    {
        $start = CarbonImmutable::parse($month.'-01');

        return PayrollEmployee::with(['leaves', 'pays'])
            ->where(fn ($query) => $query->whereNull('joining_date')->orWhereDate('joining_date', '<=', $start->endOfMonth()))
            ->where(fn ($query) => $query
                ->where(fn ($working) => $working->where('status', 'Active')->where(fn ($exit) => $exit->whereNull('exit_date')->orWhereDate('exit_date', '>=', $start)))
                // Someone who has just left still gets the last salary.
                ->orWhere(fn ($left) => $left->whereNotNull('exit_kind')->whereDate('exit_date', '>=', $start)))
            ->get();
    }

    /** Works out again every draft that a change may have touched. */
    public function refreshDrafts(?string $month = null, ?int $employeeId = null): int
    {
        return DB::transaction(function () use ($month, $employeeId): int {
            $drafts = PayrollSalary::where('status', 'Draft')->when($month, fn ($query) => $query->where('payroll_month', $month))
                ->when($employeeId, fn ($query) => $query->where('employee_id', $employeeId))->orderBy('payroll_month')->lockForUpdate()->get();
            // Together and first, so that what one draft took from a loan does not limit the draft before it.
            PayrollSalaryBreakdown::whereIn('salary_id', $drafts->modelKeys())->delete();
            foreach ($drafts as $salary) {
                $this->fill($salary, PayrollEmployee::with(['leaves', 'pays'])->findOrFail($salary->employee_id));
            }
            PayrollRun::whereIn('id', $drafts->pluck('payroll_run_id')->filter()->unique())->get()->each(fn (PayrollRun $run) => $this->totalUp($run));

            return $drafts->count();
        });
    }

    public function isClosed(int $employeeId, string $month): bool
    {
        return PayrollSalary::where('employee_id', $employeeId)->where('payroll_month', $month)->whereIn('status', ['Approved', 'Paid'])->exists();
    }

    public function ensureOpen(PayrollEmployee $employee, string $month): void
    {
        if ($this->isClosed($employee->id, $month)) {
            throw ValidationException::withMessages(['general' => "The salary of {$employee->full_name} for {$month} is already approved. Use the next month."]);
        }
    }

    private function fill(PayrollSalary $salary, PayrollEmployee $employee): void
    {
        // First, so that this draft's own deductions do not count against a loan or an advance.
        $salary->breakdowns()->delete();

        $month = CarbonImmutable::parse($salary->payroll_month.'-01');
        $days = PayDays::of($employee, $month);
        ['lines' => $lines, 'taxable' => $taxable] = $this->compute($employee, $month, $days);
        $gross = round($lines->where('type', 'Earning')->sum('amount'), 2);
        $deducted = round($lines->where('type', 'Deduction')->sum('amount'), 2);

        $salary->fill([
            'basic_salary' => $days->basic, 'benefits' => round($lines->where('type', 'Benefit')->sum('amount'), 2), 'total_earnings' => $gross, 'gross_pay' => $gross, 'taxable_pay' => $taxable,
            'total_deductions' => $deducted, 'net_pay' => round($gross - $deducted, 2),
            'working_days' => $days->working, 'present_days' => $days->paid(), 'lop_days' => $days->unpaid, 'paid_leaves' => $days->leave,
        ])->save();
        $salary->breakdowns()->createMany($lines->map(fn (array $line) => array_diff_key($line, ['tax' => 1, 'pension' => 1, 'levies' => 1])));
    }

    /**
     * @return array{lines: Collection<int, array<string, mixed>>, taxable: float}
     */
    private function compute(PayrollEmployee $employee, CarbonImmutable $month, PayDays $days): array
    {
        $share = $days->share();
        $key = $month->format('Y-m');
        $rules = once(fn () => PayRules::settings($employee->institution_id));
        $assigned = PayrollEmployeePayhead::inForce($employee, $month, $month->endOfMonth())->filter(fn (PayrollEmployeePayhead $one) => $one->payhead->code !== 'BASIC');
        [$statutory, $agreed] = $assigned->partition(fn (PayrollEmployeePayhead $one) => str_starts_with((string) $one->payhead->category, 'stat-'));
        $extras = PayrollExtra::where('employee_id', $employee->id)->where('payroll_month', $key)->oldest('id')->get();
        $line = fn (string $type, string $name, float $amount, array $more = []): array => [
            'type' => $type, 'payhead_name' => $name, 'amount' => round($amount, 2), 'payhead_id' => null, 'advance_id' => null, 'staff_loan_id' => null, ...$more,
        ];

        // What was earned.
        $basic = $days->basic;
        $basicPayhead = PayrollPayhead::where('code', 'BASIC')->where('type', 'Earning')->first();
        $full = [$basicPayhead?->id => $basic];
        $earned = collect([$line('Earning', 'Basic Salary', $basic * $share, ['payhead_id' => $basicPayhead?->id, 'tax' => 'month', 'pension' => true, 'levies' => true])]);
        foreach ($agreed->filter(fn ($one) => $one->payhead->type === 'Earning') as $one) {
            $full[$one->payhead_id] = $this->agreedAmount($one, $basic, $full, $key);
            $earned->push($line('Earning', $one->payhead->name, $full[$one->payhead_id] * $share, [
                'payhead_id' => $one->payhead_id, 'tax' => $one->payhead->is_taxable ? 'month' : 'none', 'pension' => $one->payhead->is_pf_applicable, 'levies' => true,
            ]));
        }
        foreach ($extras->filter(fn (PayrollExtra $extra) => $extra->rule()['type'] === 'Earning') as $extra) {
            $rule = $extra->rule();
            $earned->push($line('Earning', $extra->kind.($extra->hours ? ', '.$extra->hours.' hours' : ''), (float) $extra->amount, ['tax' => $rule['tax'], 'pension' => $rule['pension'], 'levies' => $rule['levies']]));
        }
        $earned = $earned->filter(fn (array $one) => $one['amount'] > 0)->values();

        // Given in kind: taxed, never paid out. A house depends on the rest of the pay.
        $benefits = collect();
        foreach (StaffBenefit::where('employee_id', $employee->id)->inMonth($key)->get()->sortBy(fn (StaffBenefit $benefit) => $benefit->kind === 'House') as $benefit) {
            $worth = $benefit->worth($key, $earned->where('tax', 'month')->sum('amount') + $benefits->sum('amount'), $basic, $rules['loan_rate']);
            $worth > 0 && $benefits->push($line('Benefit', $benefit->label(), $worth));
        }

        // Contributions, then tax on what is left.
        $contributions = collect();
        $pension = 0.0;
        foreach ($statutory->reject(fn ($one) => $one->payhead->category === 'stat-paye') as $one) {
            $category = $one->payhead->category;
            if ($category === 'stat-emp-sdl' && once(fn () => $this->employees($key)->count()) < AppSetup::SDL_MIN_EMPLOYEES) {
                continue;
            }
            $base = $earned->where(in_array($category, ['stat-emp-sdl', 'stat-emp-wcf'], true) ? 'levies' : 'pension', true)->sum('amount');
            $amount = $one->payhead->is_percentage ? $base * $one->payhead->percentIn($key) / 100 : $this->fixedAmount($one);
            $employer = str_starts_with($category, 'stat-emp-');
            $contributions->push($line($employer ? 'Statutory' : 'Deduction', $one->payhead->nameIn($key), $amount, ['payhead_id' => $one->payhead_id]));
            $pension += $employer ? 0 : round($amount, 2);
        }

        $regular = max(0, $earned->where('tax', 'month')->sum('amount') + $benefits->sum('amount') - ($employee->is_resident ? $pension : 0));
        $yearly = $earned->where('tax', 'year')->sum('amount');
        $terminal = $earned->where('tax', 'terminal')->sum('amount');
        if ($paye = $statutory->first(fn ($one) => $one->payhead->category === 'stat-paye')) {
            // A lump sum is taxed at the rate of the usual monthly pay, not of a month cut short by leaving.
            $usual = $share > 0 ? $regular / $share : $basic;
            $years = min(6, max(1, $employee->joining_date ? (int) $employee->joining_date->diffInYears($month->endOfMonth()) : 1));
            $tax = match (true) {
                // Somebody who does not live here pays one rate on all of it, without the bands or the pension.
                ! $employee->is_resident => ($regular + $yearly + $terminal) * PayRules::NON_RESIDENT_RATE / 100,
                $employee->is_secondary => ($regular + $yearly + $terminal) * PayRules::SECONDARY_RATE / 100,
                default => $this->paye($regular, $key) + $this->spread($usual, $yearly, 12, $key) + $this->spread($usual, $terminal, 12 * $years, $key),
            };
            $contributions->push($line('Deduction', $paye->payhead->name, $tax, ['payhead_id' => $paye->payhead_id]));
        }
        $contributions = $contributions->filter(fn (array $one) => $one['amount'] > 0);

        // Everything else is taken only from what is left to pay out.
        $kept = collect();
        $net = $earned->sum('amount') - $contributions->where('type', 'Deduction')->sum('amount');
        $take = function (string $name, float $amount, array $more = []) use (&$net, $kept, $line): void {
            $amount = round(min($amount, max(0, $net)), 2);
            if ($amount > 0) {
                $kept->push($line('Deduction', $name, $amount, $more));
                $net -= $amount;
            }
        };
        foreach (StaffLoan::where('employee_id', $employee->id)->where('status', 'Active')->where('first_month', '<=', $key)->with('loan')->get()->sortBy(fn (StaffLoan $loan) => $loan->lender !== StaffLoan::HESLB) as $loan) {
            $take($loan->lender.' loan', $loan->due($basic * $share, $key), ['staff_loan_id' => $loan->id]);
        }
        foreach ($agreed->filter(fn ($one) => $one->payhead->type === 'Deduction') as $one) {
            $take($one->payhead->name, $this->agreedAmount($one, $basic, $full, $key) * $share, ['payhead_id' => $one->payhead_id]);
        }
        $lost = 0.0;
        foreach ($extras->filter(fn (PayrollExtra $extra) => $extra->rule()['type'] === 'Deduction') as $extra) {
            $mayLose = self::mostForLoss($earned->sum('amount')) - $lost;
            $amount = isset($extra->rule()['quarter']) ? min((float) $extra->amount, max(0, $mayLose)) : (float) $extra->amount;
            $lost += isset($extra->rule()['quarter']) ? $amount : 0;
            $take($extra->kind, $amount);
        }
        // There is no later salary to take the rest from when someone leaves.
        $last = $employee->exit_date && $employee->exit_date->lte($month->endOfMonth());
        foreach ($employee->advances()->where('status', 'Active')->when(! $last, fn ($query) => $query->where('first_month', '<=', $key))->oldest('id')->get() as $advance) {
            $take('Salary advance', $last ? $advance->notYetTaken() : min($advance->installment(), $advance->notYetTaken()), ['advance_id' => $advance->id]);
        }

        return ['lines' => $earned->concat($benefits)->concat($contributions)->concat($kept)->values(), 'taxable' => round($regular + $yearly + $terminal, 2)];
    }

    /** Extra tax when a sum is added in equal parts to this many months. */
    private function spread(float $monthly, float $sum, int $months, string $month): float
    {
        return $sum > 0 ? round(($this->paye($monthly + $sum / $months, $month) - $this->paye($monthly, $month)) * $months, 2) : 0.0;
    }

    private function paye(float $taxable, string $month): float
    {
        return PayeBand::inMonth(once(fn () => PayeBand::orderBy('band_from')->get()), $month)->sum(function (PayeBand $band) use ($taxable): float {
            $upTo = $band->band_to === null ? $taxable : min($taxable, (float) $band->band_to);

            return max(0, $upTo - (float) $band->band_from) * (float) $band->rate_pct / 100;
        });
    }

    /** @param  array<int|string, float>  $full  Full monthly amounts of the earnings so far, by payhead. */
    private function agreedAmount(PayrollEmployeePayhead $one, float $basic, array $full, string $month): float
    {
        return $one->payhead->is_percentage
            ? ($full[$one->payhead->percentage_of] ?? $basic) * $one->payhead->percentIn($month) / 100
            : $this->fixedAmount($one);
    }

    private function fixedAmount(PayrollEmployeePayhead $one): float
    {
        return (float) $one->amount > 0 ? (float) $one->amount : (float) $one->payhead->default_amount;
    }

    private function totalUp(PayrollRun $run): void
    {
        $salaries = PayrollSalary::where('payroll_run_id', $run->id)->where('status', '!=', 'Cancelled')->get();
        $run->update([
            'total_employees' => $salaries->count(), 'total_gross' => $salaries->sum('gross_pay'), 'total_deductions' => $salaries->sum('total_deductions'), 'total_net' => $salaries->sum('net_pay'),
        ]);
    }

    /** Posts a salary to the books. Two people may press at once; only the first does anything. */
    public function approve(PayrollSalary $salary, int $userId): ?JournalEntry
    {
        return DB::transaction(function () use ($salary, $userId): ?JournalEntry {
            $this->ensureStill($salary, 'Draft', 'is no longer a draft. Somebody else approved or cancelled it just now.');

            return $this->post($salary, $userId);
        });
    }

    private function post(PayrollSalary $salary, int $userId): ?JournalEntry
    {
        $journals = app(JournalPoster::class);
        $journal = $journals->post($journals->salaryApproved($salary, $userId), again: $journals->isUndone('payroll_salary', $salary->id));

        $salary->update([
            'status' => 'Approved',
            'approved_by' => $userId,
            'approved_at' => now(),
            'journal_id' => $journal?->id,
        ]);
        $salary->breakdowns()->whereNotNull('advance_id')->with('advance')->get()->each(fn ($item) => $item->advance->closeWhenRepaid());
        $this->payOwnLoans($salary, $userId);
        $this->carryOver($salary, $userId);
        AuditLog::record('APPROVE', $salary, $salary->employee->emp_no, "Approved the {$salary->payroll_month} salary of {$salary->employee->full_name}, TZS ".number_format((float) $salary->net_pay).' net');

        return $journal;
    }

    private function ensureStill(PayrollSalary $salary, string $status, string $problem): void
    {
        PayrollSalary::whereKey($salary->id)->lockForUpdate()->first();
        $salary->refresh();
        if ($salary->status !== $status) {
            throw new \DomainException("The {$salary->payroll_month} salary of {$salary->employee->full_name} {$problem}");
        }
    }

    /**
     * One-off deductions of a month that the salary is too small for.
     *
     * @return Collection<string, float> Kind => what is left to take.
     */
    public function notCovered(PayrollSalary $salary): Collection
    {
        $wanted = PayrollExtra::where('employee_id', $salary->employee_id)->where('payroll_month', $salary->payroll_month)->whereIn('kind', array_keys(array_filter(PayrollExtra::KINDS, fn (array $rule) => $rule['type'] === 'Deduction')))->get()
            ->groupBy('kind')->map(fn (Collection $extras) => (float) $extras->sum('amount'));

        return $wanted->map(fn (float $amount, string $kind) => round($amount - $salary->breakdowns->where('type', 'Deduction')->whereNull('payhead_id')->whereNull('advance_id')->whereNull('staff_loan_id')->where('payhead_name', $kind)->sum('amount'), 2))
            ->filter(fn (float $left) => $left > 0)->toBase();
    }

    /** What a deduction could not take waits in the next month, so nobody has to remember it. */
    private function carryOver(PayrollSalary $salary, int $userId): void
    {
        $month = CarbonImmutable::parse($salary->payroll_month.'-01');
        $left = $this->notCovered($salary->load('breakdowns'));
        if ($left->isEmpty() || ($salary->employee->exit_date && $salary->employee->exit_date->lte($month->endOfMonth()))) {
            return;
        }
        do {
            $month = $month->addMonth();
        } while ($this->isClosed($salary->employee_id, $month->format('Y-m')));
        foreach ($left as $kind => $amount) {
            PayrollExtra::create(['institution_id' => $salary->institution_id, 'employee_id' => $salary->employee_id, 'payroll_month' => $month->format('Y-m'), 'kind' => $kind, 'amount' => $amount, 'note' => 'The rest of '.$salary->payroll_month, 'created_by' => $userId, 'carried_from' => $salary->id]);
        }
    }

    /** What was kept back for a loan of this institution becomes a payment on that loan. */
    private function payOwnLoans(PayrollSalary $salary, int $userId): void
    {
        foreach ($salary->breakdowns()->whereNotNull('staff_loan_id')->with('staffLoan.loan')->get()->filter(fn (PayrollSalaryBreakdown $line) => $line->staffLoan->loan_id !== null) as $line) {
            if (! $line->staffLoan->isRunning()) {
                throw new \DomainException("The loan {$line->staffLoan->loan?->loan_no} of {$salary->employee->full_name} is no longer running. Work the salaries out again first.");
            }
            $payment = app(RepaymentService::class)->record($line->staffLoan->loan, (float) $line->amount, today(), JournalPoster::FROM_SALARY, 'Kept back from the salary of '.$salary->payroll_month, $userId, allowExcess: true);
            $line->update(['loan_repayment_id' => $payment->id]);
        }
    }

    public function pay(PayrollSalary $salary, string $mode, int $userId): void
    {
        DB::transaction(function () use ($salary, $mode, $userId): void {
            $this->ensureStill($salary, 'Approved', 'is not waiting to be paid. Somebody else paid it or took it back just now.');
            $salary->update(['status' => 'Paid', 'payment_date' => today(), 'payment_mode' => $mode]);

            // Salaries approved before payables existed already took the money out of the bank.
            $owes = JournalEntryLine::where('journal_id', $salary->journal_id)
                ->whereHas('coa', fn ($query) => $query->where('code', JournalPoster::SALARIES_PAYABLE))->exists();
            if ($owes) {
                $journals = app(JournalPoster::class);
                $journals->post($journals->salaryPaid($salary, $userId), again: $journals->isUndone('payroll_payment', $salary->id));
            }
            AuditLog::record('PAY', $salary, $salary->employee->emp_no, "Paid the {$salary->payroll_month} salary of {$salary->employee->full_name}, TZS ".number_format((float) $salary->net_pay).", {$mode}");
            app(Payslips::class)->paid($salary);
        });
    }

    /** The bank sent the money back, or it never left: the salary is owed again. */
    public function unpay(PayrollSalary $salary, string $reason, int $userId): void
    {
        DB::transaction(function () use ($salary, $reason, $userId): void {
            $salary = $this->locked($salary, 'Paid', 'Only a paid salary has a payment to take back.');
            app(JournalPoster::class)->undo('payroll_payment', $salary->id, $reason, $userId);
            $salary->update(['status' => 'Approved', 'payment_date' => null, 'payment_mode' => null, 'slip_due_at' => null, 'slip_sent_at' => null, 'slip_way' => null, 'slip_seen_at' => null]);
            AuditLog::record('REVERSE', $salary, $salary->employee->emp_no, "Took back the payment of the {$salary->payroll_month} salary of {$salary->employee->full_name}: {$reason}");
        });
    }

    /** An approved salary becomes a draft again: the books are turned back, and it follows every change made since. */
    public function reopen(PayrollSalary $salary, string $reason, int $userId): void
    {
        DB::transaction(function () use ($salary, $reason, $userId): void {
            $salary = $this->locked($salary, 'Approved', 'Only a salary that is approved and not paid can become a draft again. Take its payment back first.');
            $this->ensureNotHandedOver($salary);
            $carried = PayrollExtra::where('carried_from', $salary->id)->get();
            if ($closed = $carried->first(fn (PayrollExtra $extra) => $this->isClosed($extra->employee_id, $extra->payroll_month))) {
                throw new \DomainException("The rest of a deduction was taken from the salary of {$closed->payroll_month}, which is approved. Take that one back first.");
            }
            $carried->each->delete();
            $lines = $salary->breakdowns()->with(['loanRepayment', 'advance'])->get();
            foreach ($lines->pluck('loanRepayment')->filter() as $payment) {
                app(RepaymentService::class)->reverse($payment, $reason, $userId);
            }
            app(JournalPoster::class)->undo('payroll_salary', $salary->id, $reason, $userId);
            $salary->update(['status' => 'Draft', 'approved_by' => null, 'approved_at' => null, 'journal_id' => null]);
            $lines->pluck('advance')->filter()->where('status', 'Repaid')->each(fn (StaffAdvance $advance) => $advance->balance() > 0 && $advance->update(['status' => 'Active']));
            $salary->breakdowns()->whereNotNull('loan_repayment_id')->update(['loan_repayment_id' => null]);
            $this->refreshDrafts(null, $salary->employee_id);
            AuditLog::record('REVERSE', $salary, $salary->employee->emp_no, "Took back the approval of the {$salary->payroll_month} salary of {$salary->employee->full_name}: {$reason}");
        });
    }

    private function locked(PayrollSalary $salary, string $status, string $problem): PayrollSalary
    {
        $salary = PayrollSalary::whereKey($salary->id)->with('employee')->lockForUpdate()->firstOrFail();
        if ($salary->status !== $status) {
            throw new \DomainException($problem);
        }

        return $salary;
    }

    /** Tax and contributions already handed over cannot be taken out from under their payment. */
    private function ensureNotHandedOver(PayrollSalary $salary): void
    {
        $returns = app(StatutoryReturns::class);
        $due = $returns->due($salary->payroll_month);
        foreach ($returns->amounts(collect([$salary->load(['breakdowns.payhead', 'breakdowns.staffLoan'])])) as $category => $amount) {
            if ($amount > round($due[$category] ?? 0, 2)) {
                throw new \DomainException(StatutoryReturns::CATEGORIES[$category]." of {$salary->payroll_month} was already handed over. Reverse that payment first, under Statutory returns.");
            }
        }
    }

    public static function mostForLoss(float $gross): float
    {
        return round($gross * PayRules::LOSS_SHARE, 2);
    }

    /** What this employee earns in a month as things stand now, before anything is taken. */
    public function gross(PayrollEmployee $employee, string $month): float
    {
        $start = CarbonImmutable::parse($month.'-01');
        $employee->loadMissing(['leaves', 'pays']);

        return round($this->compute($employee, $start, PayDays::of($employee, $start))['lines']->where('type', 'Earning')->sum('amount'), 2);
    }

    /**
     * A new basic salary from a day on. Months that are already approved stay; a raise for them is paid as arrears.
     *
     * @return float The arrears added to the next salary.
     */
    public function changePay(PayrollEmployee $employee, float $amount, CarbonImmutable $from, string $reason, int $userId): float
    {
        return DB::transaction(function () use ($employee, $amount, $from, $reason, $userId): float {
            $employee->load(['pays', 'leaves']);
            $old = $employee->basicOn($from);
            $closed = PayrollSalary::where('employee_id', $employee->id)->whereIn('status', ['Approved', 'Paid'])->where('payroll_month', '>=', $from->format('Y-m'))->orderBy('payroll_month')->pluck('payroll_month');
            if ($closed->isNotEmpty() && $amount < $old) {
                throw ValidationException::withMessages(['effective_from' => "The salary of {$closed->last()} is already approved, so the pay cannot go down before the month after it."]);
            }
            $before = $closed->mapWithKeys(fn (string $month) => [$month => $this->gross($employee, $month)]);

            if ($employee->pays->isEmpty()) {
                StaffPay::create(['institution_id' => $employee->institution_id, 'employee_id' => $employee->id, 'basic_salary' => $employee->basic_salary, 'effective_from' => min($employee->joining_date ?? $from->subDay(), $from->subDay()), 'reason' => 'Before the first change']);
            }
            // A change written down later for a later day stays; only what was agreed for this same day is replaced.
            $pay = StaffPay::where('employee_id', $employee->id)->whereDate('effective_from', $from)->first() ?? new StaffPay(['institution_id' => $employee->institution_id, 'employee_id' => $employee->id, 'effective_from' => $from]);
            $pay->fill(['basic_salary' => $amount, 'reason' => $reason, 'created_by' => $userId])->save();
            $employee->load('pays');
            $employee->update(['basic_salary' => $employee->basicOn(today())]);

            $arrears = round($closed->sum(fn (string $month) => $this->gross($employee, $month) - $before[$month]), 2);
            if ($arrears > 0) {
                $month = max(CarbonImmutable::parse($closed->last().'-01')->addMonth(), CarbonImmutable::today()->startOfMonth())->format('Y-m');
                PayrollExtra::create(['institution_id' => $employee->institution_id, 'employee_id' => $employee->id, 'payroll_month' => $month, 'kind' => 'Salary arrears', 'amount' => $arrears, 'note' => 'New pay from '.$from->format('d M Y'), 'created_by' => $userId]);
            }
            $this->refreshDrafts(null, $employee->id);
            AuditLog::record('UPDATE', $employee, $employee->emp_no, "Basic salary of {$employee->full_name} from TZS ".number_format($old).' to TZS '.number_format($amount).' from '.$from->format('d M Y').": {$reason}");

            return $arrears;
        });
    }

    /** Pay agreed for a later day takes effect on that day. Runs every night. */
    public static function startNewPay(): void
    {
        PayrollEmployee::withoutGlobalScopes()->whereIn('id', StaffPay::withoutGlobalScopes()->whereDate('effective_from', '<=', today())->whereDate('effective_from', '>=', today()->subWeek())->select('employee_id'))
            ->with(['pays' => fn ($query) => $query->withoutGlobalScopes()])->get()->each(fn (PayrollEmployee $employee) => $employee->update(['basic_salary' => $employee->basicOn(today())]));
    }

    /**
     * Whose salary of these days is approved already, so that leave or absence written down now no longer changes it.
     *
     * @return list<string> Months.
     */
    public function closedMonths(int $employeeId, CarbonInterface $from, CarbonInterface $to): array
    {
        return PayrollSalary::where('employee_id', $employeeId)->whereIn('status', ['Approved', 'Paid'])->whereBetween('payroll_month', [$from->format('Y-m'), $to->format('Y-m')])->orderBy('payroll_month')->pluck('payroll_month')->all();
    }

    /**
     * What is not in order about the people paid in a month. Nothing of it stops the payroll.
     *
     * @return Collection<int, array{employee: PayrollEmployee, problems: list<string>, statutory: bool}>
     */
    public function problems(string $month): Collection
    {
        $start = CarbonImmutable::parse($month.'-01');
        $employees = $this->employees($month);
        $sector = PayRules::settings(Tenant::currentId())['sector'];
        $active = PayrollPayhead::where('category', 'like', 'stat-%')->where('status', 'Active')->pluck('category')->intersect(['stat-paye', 'stat-nssf-emp', 'stat-emp-nssf', 'stat-emp-wcf']);
        $names = ['stat-paye' => 'PAYE', 'stat-nssf-emp' => 'NSSF of the employee', 'stat-emp-nssf' => 'NSSF of the employer', 'stat-emp-wcf' => 'WCF'];
        $has = PayrollEmployeePayhead::whereIn('employee_id', $employees->modelKeys())->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $start->endOfMonth()))->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $start))
            ->with('payhead')->get()->groupBy('employee_id')->map(fn (Collection $rows) => $rows->pluck('payhead.category'));

        $drafts = PayrollSalary::where('payroll_month', $month)->where('status', 'Draft')->with(['breakdowns', 'employee'])->get()->keyBy('employee_id');
        $twins = $this->twins();

        return $employees->toBase()->map(function (PayrollEmployee $employee) use ($start, $month, $sector, $active, $names, $has, $drafts, $twins): array {
            $missing = $active->diff($has->get($employee->id, collect()));
            $basic = $employee->basicOn($start->endOfMonth());
            $least = PayRules::minimumFor($employee, $month, $sector);

            return ['employee' => $employee, 'statutory' => $missing->isNotEmpty(), 'problems' => array_values(array_filter([
                $missing->isNotEmpty() ? 'Nothing is counted for '.$missing->map(fn (string $category) => $names[$category])->implode(', ') : null,
                $basic <= 0 ? 'No basic salary' : ($least !== null && $basic < $least ? 'Basic salary TZS '.number_format($basic).' is below the lowest pay of TZS '.number_format($least) : null),
                $employee->canBePaidBy((string) $employee->pay_method) ? null : ($employee->pay_method === 'Mobile_Money' ? 'No mobile money number' : 'No bank account'),
                $employee->nssf_no ? null : 'No NSSF number',
                $employee->tin ? null : 'No TIN',
                ...$twins->get($employee->id, []),
                ...$this->doubts($drafts->get($employee->id)),
            ]))];
        })->filter(fn (array $row) => $row['problems'] !== [])->values();
    }

    /**
     * What looks wrong in a draft although nothing is missing.
     *
     * @return list<string>
     */
    private function doubts(?PayrollSalary $draft): array
    {
        if ($draft === null || $draft->gross_pay <= 0) {
            return [];
        }

        $isLast = $draft->employee->exit_date?->lte(CarbonImmutable::parse($draft->payroll_month.'-01')->endOfMonth());

        return array_values(array_filter([
            $draft->net_pay < $draft->gross_pay * PayRules::LOW_NET ? 'Takes home only TZS '.number_format((float) $draft->net_pay).' of TZS '.number_format((float) $draft->gross_pay) : null,
            ...$this->notCovered($draft)->map(fn (float $left, string $kind) => $kind.': TZS '.number_format($left).' does not fit in this salary'.($isLast ? ', and there is no later one' : ' and moves to the next month'))->values(),
        ]));
    }

    /**
     * Two names with one account or one number may be one person paid twice.
     *
     * @return Collection<int, list<string>> By employee.
     */
    private function twins(): Collection
    {
        $staff = PayrollEmployee::where('status', 'Active')->get();
        $found = [];
        foreach (['bank_account_no' => 'bank account', 'phone_money_no' => 'mobile money number', 'nssf_no' => 'NSSF number', 'tin' => 'TIN', 'id_number' => 'ID number'] as $column => $name) {
            $plain = fn (PayrollEmployee $one): string => strtoupper((string) preg_replace('/\W/', '', (string) $one->$column));
            foreach ($staff->filter(fn (PayrollEmployee $one) => $plain($one) !== '')->groupBy($plain)->filter(fn (Collection $same) => $same->count() > 1) as $same) {
                foreach ($same as $one) {
                    $found[$one->id][] = "Same {$name} as ".$same->reject(fn (PayrollEmployee $other) => $other->is($one))->pluck('full_name')->join(', ', ' and ');
                }
            }
        }

        return collect($found);
    }
}
