<?php

namespace App\Http\Controllers;

use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The payroll of a month line by line, what changed since the month before, and each employee's year. */
class PayrollReportController extends Controller
{
    public const REPORTS = ['register' => 'Payroll register', 'changes' => 'What changed', 'cost' => 'Cost by department', 'year' => 'Employees, whole year'];

    public function __invoke(Request $request, string $report = 'register'): View|StreamedResponse
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'year' => ['nullable', 'integer', 'between:2000,2100']]);
        $month = $request->query('month') ?? PayrollSalary::max('payroll_month') ?? now()->format('Y-m');
        $year = (int) ($request->query('year') ?? substr($month, 0, 4));
        $period = $report === 'year' ? (string) $year : CarbonImmutable::parse($month.'-01')->format('F Y');
        [$columns, $rows] = match ($report) {
            'register' => $this->register($month),
            'changes' => $this->changes($month),
            'cost' => $this->cost($month),
            'year' => $this->year($year),
        };

        if ($request->boolean('csv')) {
            return Csv::download("payroll-{$report}-".($report === 'year' ? $year : $month).'.csv', collect([['Number', $report === 'cost' ? 'Department' : 'Employee', ...$columns]])
                ->concat($rows->map(fn (array $row) => [$row['number'], $row['employee'], ...array_map(fn ($column) => $row['cells'][$column] ?? 0, $columns), ...($row['why'] ?? [])])));
        }

        return view('payroll.reports', compact('report', 'month', 'year', 'period', 'columns', 'rows'));
    }

    /** @return array{list<string>, Collection<int, array<string, mixed>>} */
    private function register(string $month): array
    {
        $salaries = $this->salaries($month);
        // Hours differ from one person to the next; the column is the kind of pay.
        $names = $salaries->flatMap->breakdowns->sortBy(fn ($line) => array_search($line->type, ['Earning', 'Deduction', 'Statutory'], true))
            ->groupBy('type')->map(fn (Collection $lines) => $lines->map($this->name(...))->unique()->values()->all());

        return [
            [...$names->get('Earning', []), 'Gross', ...$names->get('Deduction', []), 'Net', ...array_map(fn (string $name) => $name, $names->get('Statutory', []))],
            $salaries->map(fn (PayrollSalary $salary): array => $this->row($salary, [
                ...$salary->breakdowns->groupBy($this->name(...))->map(fn ($lines) => (float) $lines->sum('amount'))->all(), 'Gross' => (float) $salary->gross_pay, 'Net' => (float) $salary->net_pay,
            ]))->values(),
        ];
    }

    /** @return array{list<string>, Collection<int, array<string, mixed>>} */
    public function changes(string $month): array
    {
        $now = $this->salaries($month)->keyBy('employee_id');
        $before = $this->salaries(CarbonImmutable::parse($month.'-01')->subMonth()->format('Y-m'))->keyBy('employee_id');
        $lines = fn (?PayrollSalary $salary) => $salary?->breakdowns->whereNotIn('type', ['Statutory', 'Benefit'])->groupBy($this->name(...))->map(fn ($lines) => (float) $lines->sum('amount')) ?? collect();

        $rows = $now->union($before)->map(function (PayrollSalary $any, int $id) use ($now, $before, $lines): array {
            [$new, $old] = [$now->get($id), $before->get($id)];
            [$a, $b] = [$lines($new), $lines($old)];
            $why = match (true) {
                $old === null => ['No salary the month before'],
                $new === null => ['No salary this month'],
                default => $a->union($b)->keys()->map(fn (string $name) => [$name, round($a->get($name, 0) - $b->get($name, 0), 2)])
                    ->filter(fn (array $one) => $one[1] != 0)->map(fn (array $one) => $one[0].' '.($one[1] > 0 ? '+' : '-').number_format(abs($one[1])))->values()->all(),
            };

            return $this->row($any, ['Net before' => (float) $old?->net_pay, 'Net now' => (float) $new?->net_pay, 'Change' => round((float) $new?->net_pay - (float) $old?->net_pay, 2)]) + ['why' => $why];
        })->filter(fn (array $row) => $row['why'] !== [])->sortBy('employee')->values();

        return [['Net before', 'Net now', 'Change'], $rows];
    }

    /**
     * What the salaries cost the office, its own contributions on top, by department and branch.
     *
     * @return array{list<string>, Collection<int, array<string, mixed>>}
     */
    private function cost(string $month): array
    {
        $rows = $this->salaries($month)->groupBy(fn (PayrollSalary $salary) => ($salary->employee?->department ?: 'No department').'|'.($salary->employee?->branch?->name ?? 'No branch'))
            ->map(function (Collection $salaries, string $key): array {
                [$department, $branch] = explode('|', $key, 2);
                $own = (float) $salaries->flatMap->breakdowns->where('type', 'Statutory')->sum('amount');
                $gross = (float) $salaries->sum('gross_pay');

                return ['person' => null, 'number' => $branch, 'employee' => $department, 'cells' => ['People' => $salaries->count(), 'Gross' => $gross, 'Paid by the employer' => $own, 'Full cost' => $gross + $own, 'Net' => (float) $salaries->sum('net_pay')]];
            })->sortKeys()->values();

        return [['People', 'Gross', 'Paid by the employer', 'Full cost', 'Net'], $rows];
    }

    /** @return array{list<string>, Collection<int, array<string, mixed>>} */
    private function year(int $year): array
    {
        $rows = PayrollSalary::with(['employee', 'breakdowns.payhead', 'breakdowns.staffLoan'])->whereIn('status', ['Approved', 'Paid'])
            ->whereBetween('payroll_month', ["{$year}-01", "{$year}-12"])->get()->groupBy('employee_id')
            ->map(function (Collection $salaries): array {
                $to = $salaries->flatMap->breakdowns->groupBy(fn (PayrollSalaryBreakdown $line) => $line->dueTo() ?? '')->map(fn ($lines) => (float) $lines->sum('amount'));

                return $this->row($salaries->first(), [
                    'Months' => $salaries->count(), 'Gross' => (float) $salaries->sum('gross_pay'), 'Taxable' => (float) $salaries->sum('taxable_pay'), 'PAYE' => $to->get('stat-paye', 0.0),
                    'NSSF employee' => $to->get('stat-nssf-emp', 0.0), 'HESLB' => $to->get('heslb', 0.0), 'Net' => (float) $salaries->sum('net_pay'),
                    'NSSF employer' => $to->get('stat-emp-nssf', 0.0), 'SDL' => $to->get('stat-emp-sdl', 0.0), 'WCF' => $to->get('stat-emp-wcf', 0.0),
                ]);
            })->sortBy('employee')->values();

        return [['Months', 'Gross', 'Taxable', 'PAYE', 'NSSF employee', 'HESLB', 'Net', 'NSSF employer', 'SDL', 'WCF'], $rows];
    }

    /** @return Collection<int, PayrollSalary> */
    private function salaries(string $month): Collection
    {
        return PayrollSalary::with(['employee.branch', 'breakdowns'])->where('payroll_month', $month)->where('status', '!=', 'Cancelled')->get()
            ->sortBy(fn (PayrollSalary $salary) => $salary->employee?->full_name)->toBase();
    }

    private function name(PayrollSalaryBreakdown $line): string
    {
        return $line->payhead_id === null ? (string) preg_replace('/, [\d.]+ hours$/', '', $line->payhead_name) : $line->payhead_name;
    }

    /**
     * @param  array<string, float|int>  $cells
     * @return array<string, mixed>
     */
    private function row(PayrollSalary $salary, array $cells): array
    {
        return ['person' => $salary->employee, 'number' => $salary->employee?->emp_no, 'employee' => (string) $salary->employee?->full_name, 'cells' => $cells];
    }
}
