<?php

namespace App\Services;

use App\Models\JournalEntry;
use App\Models\PayeBand;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use App\Models\StaffLoan;
use App\Support\AppSetup;
use App\Support\PayDays;
use Carbon\CarbonImmutable;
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

        return PayrollEmployee::with('leaves')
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
                $this->fill($salary, PayrollEmployee::with('leaves')->findOrFail($salary->employee_id));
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
        ['lines' => $lines, 'taxable' => $taxable] = $this->compute($employee, $month, $days->working > 0 ? $days->paid() / $days->working : 1);
        $gross = round($lines->where('type', 'Earning')->sum('amount'), 2);
        $deducted = round($lines->where('type', 'Deduction')->sum('amount'), 2);

        $salary->fill([
            'basic_salary' => $employee->basic_salary, 'total_earnings' => $gross, 'gross_pay' => $gross, 'taxable_pay' => $taxable,
            'total_deductions' => $deducted, 'net_pay' => round($gross - $deducted, 2),
            'working_days' => $days->working, 'present_days' => $days->paid(), 'lop_days' => $days->unpaid, 'paid_leaves' => $days->leave,
        ])->save();
        $salary->breakdowns()->createMany($lines->map(fn (array $line) => array_diff_key($line, ['tax' => 1, 'pension' => 1, 'levies' => 1])));
    }

    /**
     * @param  float  $share  Part of the month that is paid.
     * @return array{lines: Collection<int, array<string, mixed>>, taxable: float}
     */
    private function compute(PayrollEmployee $employee, CarbonImmutable $month, float $share): array
    {
        $assigned = PayrollEmployeePayhead::inForce($employee, $month, $month->endOfMonth())->filter(fn (PayrollEmployeePayhead $one) => $one->payhead->code !== 'BASIC');
        [$statutory, $agreed] = $assigned->partition(fn (PayrollEmployeePayhead $one) => str_starts_with((string) $one->payhead->category, 'stat-'));
        $extras = PayrollExtra::where('employee_id', $employee->id)->where('payroll_month', $month->format('Y-m'))->oldest('id')->get();
        $line = fn (string $type, string $name, float $amount, array $more = []): array => [
            'type' => $type, 'payhead_name' => $name, 'amount' => round($amount, 2), 'payhead_id' => null, 'advance_id' => null, 'staff_loan_id' => null, ...$more,
        ];

        // What was earned.
        $basic = (float) $employee->basic_salary;
        $basicPayhead = PayrollPayhead::where('code', 'BASIC')->where('type', 'Earning')->first();
        $full = [$basicPayhead?->id => $basic];
        $earned = collect([$line('Earning', 'Basic Salary', $basic * $share, ['payhead_id' => $basicPayhead?->id, 'tax' => 'month', 'pension' => true, 'levies' => true])]);
        foreach ($agreed->filter(fn ($one) => $one->payhead->type === 'Earning') as $one) {
            $full[$one->payhead_id] = $this->agreedAmount($one, $basic, $full);
            $earned->push($line('Earning', $one->payhead->name, $full[$one->payhead_id] * $share, [
                'payhead_id' => $one->payhead_id, 'tax' => $one->payhead->is_taxable ? 'month' : 'none', 'pension' => $one->payhead->is_pf_applicable, 'levies' => true,
            ]));
        }
        foreach ($extras->filter(fn (PayrollExtra $extra) => $extra->rule()['type'] === 'Earning') as $extra) {
            $rule = $extra->rule();
            $earned->push($line('Earning', $extra->kind.($extra->hours ? ', '.$extra->hours.' hours' : ''), (float) $extra->amount, ['tax' => $rule['tax'], 'pension' => $rule['pension'], 'levies' => $rule['levies']]));
        }
        $earned = $earned->filter(fn (array $one) => $one['amount'] > 0)->values();

        // Contributions, then tax on what is left.
        $contributions = collect();
        $pension = 0.0;
        foreach ($statutory->reject(fn ($one) => $one->payhead->category === 'stat-paye') as $one) {
            $category = $one->payhead->category;
            if ($category === 'stat-emp-sdl' && PayrollEmployee::where('status', 'Active')->count() < AppSetup::SDL_MIN_EMPLOYEES) {
                continue;
            }
            $base = $earned->where(in_array($category, ['stat-emp-sdl', 'stat-emp-wcf'], true) ? 'levies' : 'pension', true)->sum('amount');
            $amount = $one->payhead->is_percentage ? $base * (float) $one->payhead->percentage_value / 100 : $this->fixedAmount($one);
            $employer = str_starts_with($category, 'stat-emp-');
            $contributions->push($line($employer ? 'Statutory' : 'Deduction', $one->payhead->name, $amount, ['payhead_id' => $one->payhead_id]));
            $pension += $employer ? 0 : round($amount, 2);
        }

        $regular = max(0, $earned->where('tax', 'month')->sum('amount') - $pension);
        $yearly = $earned->where('tax', 'year')->sum('amount');
        $terminal = $earned->where('tax', 'terminal')->sum('amount');
        if ($paye = $statutory->first(fn ($one) => $one->payhead->category === 'stat-paye')) {
            // A lump sum is taxed at the rate of the usual monthly pay, not of a month cut short by leaving.
            $usual = $share > 0 ? $regular / $share : $basic;
            $years = min(6, max(1, $employee->joining_date ? (int) $employee->joining_date->diffInYears($month->endOfMonth()) : 1));
            $contributions->push($line('Deduction', $paye->payhead->name, $this->paye($regular) + $this->spread($usual, $yearly, 12) + $this->spread($usual, $terminal, 12 * $years), ['payhead_id' => $paye->payhead_id]));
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
        foreach (StaffLoan::where('employee_id', $employee->id)->where('status', 'Active')->where('first_month', '<=', $month->format('Y-m'))->get()->sortBy(fn (StaffLoan $loan) => $loan->lender !== StaffLoan::HESLB) as $loan) {
            $take($loan->lender.' loan', $loan->due($basic * $share), ['staff_loan_id' => $loan->id]);
        }
        foreach ($agreed->filter(fn ($one) => $one->payhead->type === 'Deduction') as $one) {
            $take($one->payhead->name, $this->agreedAmount($one, $basic, $full) * $share, ['payhead_id' => $one->payhead_id]);
        }
        foreach ($extras->filter(fn (PayrollExtra $extra) => $extra->rule()['type'] === 'Deduction') as $extra) {
            $take($extra->kind, (float) $extra->amount);
        }
        // There is no later salary to take the rest from when someone leaves.
        $last = $employee->exit_date && $employee->exit_date->lte($month->endOfMonth());
        foreach ($employee->advances()->where('status', 'Active')->when(! $last, fn ($query) => $query->where('first_month', '<=', $month->format('Y-m')))->oldest('id')->get() as $advance) {
            $take('Salary advance', $last ? $advance->notYetTaken() : min($advance->installment(), $advance->notYetTaken()), ['advance_id' => $advance->id]);
        }

        return ['lines' => $earned->concat($contributions)->concat($kept)->values(), 'taxable' => round($regular + $yearly + $terminal, 2)];
    }

    /** Extra tax when a sum is added in equal parts to this many months. */
    private function spread(float $monthly, float $sum, int $months): float
    {
        return $sum > 0 ? round(($this->paye($monthly + $sum / $months) - $this->paye($monthly)) * $months, 2) : 0.0;
    }

    private function paye(float $taxable): float
    {
        return once(fn () => PayeBand::orderBy('band_from')->get())->sum(function (PayeBand $band) use ($taxable): float {
            $upTo = $band->band_to === null ? $taxable : min($taxable, (float) $band->band_to);

            return max(0, $upTo - (float) $band->band_from) * (float) $band->rate_pct / 100;
        });
    }

    /** @param  array<int|string, float>  $full  Full monthly amounts of the earnings so far, by payhead. */
    private function agreedAmount(PayrollEmployeePayhead $one, float $basic, array $full): float
    {
        return $one->payhead->is_percentage
            ? ($full[$one->payhead->percentage_of] ?? $basic) * (float) $one->payhead->percentage_value / 100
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

    /** Posts a salary to the books. */
    public function approve(PayrollSalary $salary, int $userId): ?JournalEntry
    {
        $journals = app(JournalPoster::class);
        $journal = $journals->post($journals->salaryApproved($salary, $userId));

        $salary->update([
            'status' => 'Approved',
            'approved_by' => $userId,
            'approved_at' => now(),
            'journal_id' => $journal?->id,
        ]);
        $salary->breakdowns()->whereNotNull('advance_id')->with('advance')->get()->each(fn ($item) => $item->advance->closeWhenRepaid());

        return $journal;
    }
}
