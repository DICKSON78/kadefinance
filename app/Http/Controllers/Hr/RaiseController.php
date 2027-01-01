<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\PayrollEmployee;
use App\Services\Payroll;
use App\Services\StaffRequests;
use App\Support\PayRules;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** A new basic salary for many people at once. Each one is shown before anything is saved. */
class RaiseController extends Controller
{
    public const HOW = ['percent' => 'By a percentage', 'amount' => 'By the same amount', 'lowest' => 'Up to the lowest pay of the law'];

    public function index(Request $request): View
    {
        $data = $request->validate($this->rules(false));
        $data = [...['how' => 'percent', 'round' => 1000, 'from' => today()->startOfMonth()->addMonth()->toDateString()], ...array_filter($data, fn ($value) => $value !== null)];

        return view('hr.raise', [
            'data' => $data, 'isReady' => $data['how'] === 'lowest' || isset($data['value']),
            'rows' => $data['how'] === 'lowest' || isset($data['value']) ? $this->rows($request, $data, $this->staff($data)) : collect(),
            'departments' => PayrollEmployee::where('status', 'Active')->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'branches' => Branch::orderBy('name')->get(),
            'active' => PayrollEmployee::where('status', 'Active')->get(['id', 'basic_salary']),
        ]);
    }

    public function store(Request $request, Payroll $payroll): RedirectResponse
    {
        $data = $request->validate([...$this->rules(true), 'employees' => ['required', 'array', 'max:900'], 'employees.*' => ['integer'], 'reason' => ['required', 'string', 'max:255']], ['employees.required' => 'Choose at least one employee.']);
        $rows = $this->rows($request, $data, PayrollEmployee::with('pays')->where('status', 'Active')->whereKey($data['employees'])->get())->filter(fn (array $row) => $row['problem'] === null);
        if ($rows->isEmpty()) {
            throw ValidationException::withMessages(['employees' => 'Nobody you chose would get more.']);
        }
        $arrears = DB::transaction(fn () => $rows->sum(function (array $row) use ($request, $data, $payroll): float {
            StaffRequests::ensureMayTouchPayOf($request->user(), $row['employee']);

            return $payroll->changePay($row['employee'], $row['new'], CarbonImmutable::parse($data['from']), $data['reason'], $request->user()->id);
        }));

        return redirect()->route('hr.raise')->with('success', "New salary for {$rows->count()} ".str('employee')->plural($rows->count()).' from '.CarbonImmutable::parse($data['from'])->format('d M Y').', TZS '.number_format($rows->sum(fn (array $row) => $row['new'] - $row['old'])).' more a month.'
            .($arrears > 0 ? ' TZS '.number_format($arrears).' for months already approved is added to the next salaries.' : ''));
    }

    /** @return array<string, list<mixed>> */
    private function rules(bool $isSaving): array
    {
        $must = $isSaving ? 'required' : 'nullable';

        return [
            'how' => [$must, Rule::in(array_keys(self::HOW))],
            'value' => [$isSaving ? 'required_unless:how,lowest' : 'nullable', 'nullable', 'numeric', 'min:0.01', request('how') === 'amount' ? 'max:100000000' : 'max:100'],
            'round' => [$must, Rule::in([1, 100, 1000, 5000, 10000])],
            'from' => [$must, 'date_format:Y-m-d', 'after_or_equal:'.today()->subYear()->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString()],
            'department' => ['nullable', 'string', 'max:120'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function staff(array $data): Collection
    {
        return PayrollEmployee::with('pays')->where('status', 'Active')->whereNull('exit_date')
            ->when($data['department'] ?? null, fn ($query, $department) => $query->where('department', $department))
            ->when($data['branch_id'] ?? null, fn ($query, $branch) => $query->where('branch_id', $branch))->orderBy('first_name')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  Collection<int, PayrollEmployee>  $staff
     * @return Collection<int, array{employee: PayrollEmployee, old: float, new: float, problem: ?string}>
     */
    private function rows(Request $request, array $data, Collection $staff): Collection
    {
        $from = CarbonImmutable::parse($data['from']);

        return $staff->toBase()->map(function (PayrollEmployee $employee) use ($request, $data, $from): array {
            $old = $employee->basicOn($from);
            $least = PayRules::minimumFor($employee, $from->format('Y-m'));
            $wanted = match ($data['how']) {
                'percent' => $old * (1 + $data['value'] / 100), 'amount' => $old + $data['value'], default => max($old, $least ?? 0),
            };
            // Rounded up, so that nobody gets less than was agreed.
            $new = $wanted > $old ? ceil(round($wanted, 2) / $data['round']) * $data['round'] : $old;

            return ['employee' => $employee, 'old' => $old, 'new' => (float) $new, 'least' => $least, 'problem' => match (true) {
                $employee->joining_date !== null && $employee->joining_date->gt($from) => 'Starts work after this day',
                $old <= 0 => 'Has no basic salary yet',
                ! StaffRequests::mayTouchPayOf($request->user(), $employee) => 'Your own pay. Someone else has to do it',
                $new <= $old => 'Already at or above it',
                default => null,
            }];
        });
    }
}
