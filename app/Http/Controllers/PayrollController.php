<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\PayeBand;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PayrollController extends Controller
{
    public function index(Request $request)
    {
        $month = $request->input('month', PayrollSalary::query()->max('payroll_month') ?? now()->format('Y-m'));

        $salaries = PayrollSalary::with(['employee', 'run'])
            ->where('payroll_month', $month)
            ->latest('id')
            ->get();

        return view('payroll.index', [
            'month'    => $month,
            'salaries' => $salaries,
            'runs'     => PayrollRun::latest('id')->take(10)->get(),
            'stats'    => [
                'employees' => PayrollEmployee::where('status', 'Active')->count(),
                'gross'     => $salaries->sum('gross_pay'),
                'ded'       => $salaries->sum('total_deductions'),
                'net'       => $salaries->sum('net_pay'),
                'month'     => $month,
            ],
        ]);
    }

    /**
     * Payroll bank file export for approved salaries in a given month.
     * Produces a fixed-width bank payment file (account-information + names +
     * net amounts) suitable for bank bulk-upload, plus a CSV companion.
     */
    public function bankFile(Request $request)
    {
        $month = $request->input('month', now()->format('Y-m'));
        $format = $request->input('format', 'csv');

        $salaries = PayrollSalary::with('employee')
            ->where('payroll_month', $month)
            ->whereIn('status', ['Approved', 'Paid'])
            ->get()
            ->filter(fn ($s) => $s->employee);

        if ($salaries->isEmpty()) {
            return back()->withErrors(['general' => 'No approved/paid salaries for ' . $month . ' to export.']);
        }

        $rows = $salaries->map(fn ($s) => [
            'bank'        => strtoupper(preg_replace('/[^A-Za-z0-9 ]/', '', (string) ($s->employee->bank_name ?? 'BANK'))),
            'account_no'  => (string) preg_replace('/[^0-9]/', '', (string) ($s->employee->bank_account_no ?? '')),
            'full_name'   => strtoupper($s->employee->full_name),
            'net_pay'     => number_format((float) $s->net_pay, 2, '.', ''),
        ]);

        if ($format === 'txt') {
            $out = '';
            foreach ($rows as $r) {
                if ($r['account_no'] === '' || (float) $r['net_pay'] <= 0) {
                    continue;
                }
                $out .= str_pad($r['account_no'], 12)
                    . '|' . str_pad($r['full_name'], 40)
                    . '|' . str_pad($r['net_pay'], 15) . "\n";
            }

            return response($out)->withHeaders([
                'Content-Type' => 'text/plain; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="PayrollBankFile_' . $month . '.txt"',
            ]);
        }

        $out = "\xEF\xBB\xBF";
        $out .= "Bank,Account No,Full Name,Net Pay (TZS)\n";
        foreach ($rows as $r) {
            $out .= $this->csvCell($r['bank']) . ','
                . $this->csvCell($r['account_no']) . ','
                . $this->csvCell($r['full_name']) . ','
                . $r['net_pay'] . "\n";
        }

        return response($out)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="PayrollBankFile_' . $month . '.csv"',
        ]);
    }

    protected function csvCell(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        if (str_contains($value, ',') || str_contains($value, '"')) {
            $value = '"' . str_replace('"', '""', $value) . '"';
        }
        return $value;
    }

    public function employees()
    {
        return view('payroll.employees', [
            'employees' => PayrollEmployee::with(['branch', 'salaries'])->latest('id')->get(),
        ]);
    }

    public function employeeCreate()
    {
        return view('payroll.employee_form', [
            'employee' => null,
            'users'    => \App\Models\User::when(auth()->user()?->institution_id, fn ($q) => $q->where('institution_id', auth()->user()->institution_id))->orderBy('name')->get(),
            'branches' => \App\Models\Branch::orderBy('name')->get(),
        ]);
    }

    public function employeeStore(Request $request)
    {
        $data = $request->validate([
            'emp_no'          => ['required', 'string', 'max:60'],
            'user_id'         => ['nullable', 'exists:users,id'],
            'first_name'      => ['nullable', 'string', 'max:255'],
            'last_name'       => ['nullable', 'string', 'max:255'],
            'gender'          => ['nullable', 'string', 'max:20'],
            'dob'             => ['nullable', 'date'],
            'phone'           => ['nullable', 'string', 'max:60'],
            'email'           => ['nullable', 'email', 'max:120'],
            'address'         => ['nullable', 'string', 'max:255'],
            'designation'     => ['nullable', 'string', 'max:120'],
            'department'      => ['nullable', 'string', 'max:120'],
            'employment_type' => ['nullable', 'string', 'max:40'],
            'joining_date'    => ['nullable', 'date'],
            'exit_date'       => ['nullable', 'date'],
            'bank_name'       => ['nullable', 'string', 'max:120'],
            'bank_account_no' => ['nullable', 'string', 'max:60'],
            'basic_salary'    => ['nullable', 'numeric', 'min:0'],
            'status'          => ['nullable', 'string', 'max:40'],
            'branch_id'       => ['nullable', 'exists:branches,id'],
        ]);

        $isNew = empty($request->input('id'));
        $employee = $isNew
            ? PayrollEmployee::create(array_merge($data, [
                'status'         => $data['status'] ?? 'Active',
                'institution_id' => $request->user()?->institution_id,
                'created_by'     => $request->user()?->id,
            ]))
            : tap(PayrollEmployee::findOrFail($request->input('id')))->update($data);

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'username'   => $request->user()->name,
            'action'     => $isNew ? 'CREATE' : 'UPDATE',
            'entity_type' => 'PayrollEmployee',
            'entity_id'  => $employee->id,
            'entity_code' => $employee->emp_no,
            'summary'    => ($isNew ? 'Created' : 'Updated') . ' employee ' . $employee->full_name,
            'old_values' => $isNew ? [] : $employee->getOriginal(),
            'new_values' => $employee->getAttributes(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $employee->institution_id,
        ]);

        return redirect()->route('payroll.employees.show', $employee)
            ->with('success', 'Employee "' . $employee->full_name . '" ' . ($isNew ? 'created.' : 'updated.'));
    }

    public function employeeShow(PayrollEmployee $employee)
    {
        return view('payroll.employee_show', [
            'employee'   => $employee->load(['branch', 'user']),
            'payheads'   => PayrollPayhead::where('status', 'Active')->orderBy('name')->get(),
            'assigns'    => $employee->payheads()->with('payhead')->latest('id')->get(),
            'salaries'   => $employee->salaries()->latest('id')->take(12)->get(),
            'leaves'     => $employee->leaves()->latest('id')->get(),
            'allLeaves'  => PayrollLeave::with('employee')->latest('id')->take(12)->get(),
        ]);
    }

    public function employeeToggle(Request $request, PayrollEmployee $employee)
    {
        $employee->update(['status' => $employee->status === 'Active' ? 'Inactive' : 'Active']);

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'username'   => $request->user()->name,
            'action'     => 'UPDATE',
            'entity_type' => 'PayrollEmployee',
            'entity_id'  => $employee->id,
            'entity_code' => $employee->emp_no,
            'summary'    => ($employee->status === 'Active' ? 'Activated' : 'Deactivated') . ' employee ' . $employee->full_name,
            'old_values' => ['status' => $employee->status === 'Active' ? 'Inactive' : 'Active'],
            'new_values' => ['status' => $employee->status],
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $employee->institution_id,
        ]);

        return back()->with('success', 'Employee "' . $employee->full_name . '" ' . ($employee->status === 'Active' ? 'activated.' : 'deactivated.'));
    }

    public function payheads()
    {
        return view('payroll.payheads', [
            'payheads' => PayrollPayhead::with('coa')->latest('id')->get(),
            'coas'     => Coa::orderBy('code')->get(),
        ]);
    }

    public function payheadsStore(Request $request)
    {
        $data = $request->validate([
            'id'                => ['nullable', 'exists:payroll_payheads,id'],
            'code'              => ['required', 'string', 'max:60'],
            'name'              => ['required', 'string', 'max:120'],
            'type'              => ['required', 'in:Earning,Deduction'],
            'category'          => ['nullable', 'string', 'max:60'],
            'is_taxable'        => ['nullable', 'boolean'],
            'is_pf_applicable'  => ['nullable', 'boolean'],
            'default_amount'    => ['nullable', 'numeric', 'min:0'],
            'is_percentage'     => ['nullable', 'boolean'],
            'percentage_of'     => ['nullable', 'exists:payroll_payheads,id'],
            'percentage_value'  => ['nullable', 'numeric', 'min:0', 'max:100'],
            'coa_id'            => ['nullable', 'exists:coas,id'],
            'status'            => ['nullable', 'string', 'max:20'],
        ]);

        $isNew = empty($request->input('id'));

        $payhead = $isNew
            ? PayrollPayhead::create(array_merge($data, [
                'is_percentage' => $request->boolean('is_percentage'),
                'status'        => $data['status'] ?? 'Active',
                'institution_id' => $request->user()?->institution_id,
                'created_by'    => $request->user()?->id,
            ]))
            : tap(PayrollPayhead::findOrFail($request->input('id')))->update(array_merge($data, [
                'is_percentage' => $request->boolean('is_percentage'),
            ]));

        AuditLog::create([
            'user_id'    => $request->user()->id,
            'username'   => $request->user()->name,
            'action'     => $isNew ? 'CREATE' : 'UPDATE',
            'entity_type' => 'PayrollPayhead',
            'entity_id'  => $payhead->id,
            'entity_code' => $payhead->code,
            'summary'    => ($isNew ? 'Created' : 'Updated') . ' payhead ' . $payhead->name,
            'old_values' => $isNew ? [] : $payhead->getOriginal(),
            'new_values' => $payhead->getAttributes(),
            'ip_address' => $request->ip(),
            'user_agent' => $request->header('User-Agent'),
            'institution_id' => $payhead->institution_id,
        ]);

        return redirect()->route('payroll.payheads')->with('success', 'Payhead "' . $payhead->name . '" ' . ($isNew ? 'created.' : 'updated.'));
    }

    public function payheadsToggle(Request $request, PayrollPayhead $payhead)
    {
        $payhead->update(['status' => $payhead->status === 'Active' ? 'Inactive' : 'Active']);

        return redirect()->route('payroll.payheads')
            ->with('success', 'Payhead "' . $payhead->name . '" ' . ($payhead->status === 'Active' ? 'activated.' : 'deactivated.'));
    }

    public function payStructure(PayrollEmployee $employee)
    {
        return view('payroll.pay_structure', [
            'employee' => $employee,
            'payheads' => PayrollPayhead::where('status', 'Active')->orderBy('name')->get(),
            'assigns'  => $employee->payheads()->with('payhead')->latest('id')->get(),
        ]);
    }

    public function payStructureStore(Request $request, PayrollEmployee $employee)
    {
        $data = $request->validate([
            'payhead_id'    => ['required', 'exists:payroll_payheads,id'],
            'amount'        => ['required', 'numeric', 'min:0'],
            'effective_from' => ['nullable', 'date'],
        ]);

        PayrollEmployeePayhead::where('employee_id', $employee->id)
            ->where('payhead_id', $data['payhead_id'])
            ->update(['is_active' => false, 'effective_to' => $data['effective_from'] ?? today()]);

        PayrollEmployeePayhead::create([
            'employee_id'    => $employee->id,
            'payhead_id'     => $data['payhead_id'],
            'amount'         => $data['amount'],
            'effective_from' => $data['effective_from'] ?? today(),
            'is_active'      => true,
            'created_by'     => $request->user()?->id,
        ]);

        return redirect()->route('payroll.pay_structure', $employee)
            ->with('success', 'Pay structure updated.');
    }

    public function process(Request $request)
    {
        $request->validate(['payroll_month' => ['required', 'regex:/^\d{4}-\d{2}$/']]);
        $month = $request->input('payroll_month');

        $monthStart = Carbon::parse($month . '-01')->startOfMonth();
        $monthEnd   = $monthStart->copy()->endOfMonth();

        $employees = PayrollEmployee::with(['activePayheads.payhead', 'leaves'])
            ->where('status', 'Active')
            ->where(function ($q) use ($monthEnd) {
                $q->whereNull('joining_date')->orWhere('joining_date', '<=', $monthEnd);
            })
            ->where(function ($q) use ($monthEnd) {
                $q->whereNull('exit_date')->orWhere('exit_date', '>', $monthEnd);
            })
            ->get();

        if ($employees->isEmpty()) {
            return back()->withErrors(['general' => 'No active employees for ' . $month]);
        }

        $workingDays = $this->workingDaysInMonth($monthStart);
        $existingIds = PayrollSalary::where('payroll_month', $month)->pluck('employee_id')->all();

        $totals = ['employees' => 0, 'gross' => 0.0, 'ded' => 0.0, 'net' => 0.0];
        $created = 0;

        DB::beginTransaction();
        try {
            foreach ($employees as $employee) {
                if (in_array($employee->id, $existingIds)) {
                    continue;
                }

                $lop = $this->approvedLeaveDays($employee, $monthStart, $monthEnd);
                $presentDays = max(0, $workingDays - $lop);

                $pay = $this->computePay($employee, $workingDays, $presentDays);
                $earnings = $pay['earnings'];
                $deductions = $pay['deductions'];
                $statutory = $pay['statutory'];

                $gross = round(array_sum($earnings['amounts']), 2);
                $ded   = round(array_sum($deductions['amounts']), 2);
                $net   = round($gross - $ded, 2);

                $salary = PayrollSalary::create([
                    'employee_id'     => $employee->id,
                    'payroll_month'   => $month,
                    'basic_salary'    => $employee->basic_salary,
                    'total_earnings'  => $gross,
                    'total_deductions'=> $ded,
                    'gross_pay'       => $gross,
                    'net_pay'         => $net,
                    'working_days'    => $workingDays,
                    'present_days'    => $presentDays,
                    'lop_days'        => $lop,
                    'paid_leaves'     => $lop,
                    'status'          => 'Draft',
                ]);

                foreach (['earnings' => $earnings['items'], 'deductions' => $deductions['items']] as $type => $items) {
                    foreach ($items as $item) {
                        PayrollSalaryBreakdown::create([
                            'salary_id'    => $salary->id,
                            'payhead_id'   => $item['payhead_id'],
                            'payhead_name' => $item['name'],
                            'type'         => $type === 'earnings' ? 'Earning' : 'Deduction',
                            'amount'       => $item['amount'],
                        ]);
                    }
                }

                foreach ($statutory as $item) {
                    PayrollSalaryBreakdown::create([
                        'salary_id'    => $salary->id,
                        'payhead_id'   => $item['payhead_id'],
                        'payhead_name' => $item['name'],
                        'type'         => 'Statutory',
                        'amount'       => $item['amount'],
                    ]);
                }

                $totals['employees']++;
                $totals['gross'] += $gross;
                $totals['ded'] += $ded;
                $totals['net'] += $net;
                $created++;
            }

            if ($created > 0) {
                $run = PayrollRun::create([
                    'run_no'          => 'PAY-' . str_replace('-', '', $month) . '-' . str_pad((PayrollRun::max('id') ?? 0) + 1, 3, '0', STR_PAD_LEFT),
                    'payroll_month'   => $month,
                    'total_employees' => $totals['employees'],
                    'total_gross'     => $totals['gross'],
                    'total_deductions'=> $totals['ded'],
                    'total_net'       => $totals['net'],
                    'status'          => 'Completed',
                    'processed_by'    => $request->user()?->id,
                    'processed_at'    => now(),
                ]);

                PayrollSalary::where('payroll_month', $month)->whereNull('payroll_run_id')
                    ->update(['payroll_run_id' => $run->id]);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return redirect()->route('payroll.index', ['month' => $month])
            ->with('success', 'Payroll processed for ' . $month . ': ' . $created . ' salary/s created.');
    }

    protected function computePay(PayrollEmployee $employee, int $workingDays, int $presentDays): array
    {
        $basicPayhead = PayrollPayhead::where('code', 'BASIC')->where('type', 'Earning')->first();
        $basic = (float) $employee->basic_salary;

        $earnById = [];
        $earnItems = [];
        $dedItems = [];
        $statutoryItems = [];
        $payePayhead = null;
        $nssfEmpAmount = 0.0;

        if ($basicPayhead) {
            $earnById[$basicPayhead->id] = $basic;
            $earnItems[] = ['payhead_id' => $basicPayhead->id, 'name' => 'Basic Salary', 'amount' => $basic];
        } elseif ($basic > 0) {
            $earnItems[] = ['payhead_id' => null, 'name' => 'Basic Salary', 'amount' => $basic];
        }

        foreach ($employee->activePayheads as $assign) {
            $ph = $assign->payhead;
            if (! $ph || $ph->status !== 'Active') {
                continue;
            }

            if ($ph->category === 'stat-paye') {
                $payePayhead = $ph;
                continue;
            }

            if (str_starts_with((string) $ph->category, 'stat-emp-')) {
                $amount = $this->payheadAmount($ph, $assign, $basic, $earnById);
                if ($amount > 0) {
                    $statutoryItems[] = ['payhead_id' => $ph->id, 'name' => $ph->name, 'amount' => round($amount, 2)];
                }
                continue;
            }

            $amount = $this->payheadAmount($ph, $assign, $basic, $earnById);
            if ($amount <= 0) {
                continue;
            }

            if ($ph->type === 'Deduction') {
                if ($ph->category === 'stat-nssf-emp') {
                    $nssfEmpAmount = round($amount, 2);
                }
                $dedItems[] = ['payhead_id' => $ph->id, 'name' => $ph->name, 'amount' => round($amount, 2)];
            } else {
                $earnById[$ph->id] = round($amount, 2);
                $earnItems[] = ['payhead_id' => $ph->id, 'name' => $ph->name, 'amount' => round($amount, 2)];
            }
        }

        $ratio = $workingDays > 0 && $presentDays < $workingDays ? $presentDays / $workingDays : 1;

        if ($ratio < 1) {
            foreach ($earnItems as &$item) {
                $item['amount'] = round($item['amount'] * $ratio, 2);
            }
            unset($item);
            foreach ($dedItems as &$item) {
                $item['amount'] = round($item['amount'] * $ratio, 2);
            }
            unset($item);
            $basic = round($basic * $ratio, 2);
            $nssfEmpAmount = round($nssfEmpAmount * $ratio, 2);
        }

        if ($payePayhead) {
            $taxable = max(0, $basic - $nssfEmpAmount);
            $paye = $this->payeLiability($taxable);
            if ($paye > 0) {
                $dedItems[] = ['payhead_id' => $payePayhead->id, 'name' => $payePayhead->name, 'amount' => $paye];
            }
        }

        return [
            'earnings'   => ['items' => $earnItems, 'amounts' => array_column($earnItems, 'amount')],
            'deductions' => ['items' => $dedItems, 'amounts' => array_column($dedItems, 'amount')],
            'statutory'  => $statutoryItems,
        ];
    }

    protected function payeLiability(float $taxable): float
    {
        $bands = PayeBand::orderBy('band_from')->get();
        $tax = 0.0;

        foreach ($bands as $band) {
            $from = (float) $band->band_from;
            $to   = $band->band_to !== null ? (float) $band->band_to : null;

            if ($taxable <= $from) {
                continue;
            }

            $inBand = min($taxable, $to ?? PHP_FLOAT_MAX) - $from;
            $tax += $inBand * (float) $band->rate_pct / 100;
        }

        return round($tax, 2);
    }

    protected function payheadAmount($ph, $assign, float $basic, array $earnById): float
    {
        $base = (float) $assign->amount;
        if ($base <= 0) {
            $base = (float) $ph->default_amount;
        }

        if (! $ph->is_percentage) {
            return $base;
        }

        $pc   = (float) $ph->percentage_value;
        $baseAmount = $ph->percentage_of && isset($earnById[$ph->percentage_of])
            ? (float) $earnById[$ph->percentage_of]
            : $basic;

        return $baseAmount * $pc / 100;
    }

    protected function workingDaysInMonth(Carbon $start): int
    {
        $days = 0;
        $cursor = $start->copy();
        while ($cursor->month === $start->month) {
            if ($cursor->dayOfWeek !== Carbon::SATURDAY && $cursor->dayOfWeek !== Carbon::SUNDAY) {
                $days++;
            }
            $cursor->addDay();
        }
        return $days;
    }

    protected function approvedLeaveDays(PayrollEmployee $employee, Carbon $start, Carbon $end): int
    {
        $days = 0;
        foreach ($employee->leaves->where('status', 'Approved') as $leave) {
            $from = $leave->leave_from->copy();
            $to   = $leave->leave_to->copy();
            $overlapFrom = $from->lessThan($start) ? $start : $from;
            $overlapTo   = $to->greaterThan($end) ? $end : $to;
            if ($overlapTo->greaterThanOrEqualTo($overlapFrom)) {
                $days += $overlapFrom->diffInDays($overlapTo) + 1;
            }
        }
        return $days;
    }

    public function salaryApprove(Request $request, PayrollSalary $salary)
    {
        if ($salary->status !== 'Draft') {
            return back()->withErrors(['general' => 'Only draft salaries can be approved.']);
        }

        $expenseCoa = Coa::where('code', '5100')->first();
        $bankCoa    = Coa::where('code', '1100')->first();

        if (! $expenseCoa || ! $bankCoa) {
            return back()->withErrors(['general' => 'COA accounts 5100 (Salaries & Wages) and 1100 (Bank Accounts) are required.']);
        }

        $deductions = $salary->breakdowns()->where('type', 'Deduction')->get();
        $statutoryDeductions = $salary->breakdowns()->where('type', 'Statutory')->get();

        $journal = DB::transaction(function () use ($salary, $expenseCoa, $bankCoa, $deductions, $statutoryDeductions, $request) {
            $je = JournalEntry::create([
                'journal_no'      => 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                'entry_date'      => $salary->payment_date ?? today(),
                'description'     => 'Salary for ' . $salary->payroll_month . ': ' . $salary->employee->full_name,
                'reference_type'  => 'payroll_salary',
                'reference_id'    => $salary->id,
                'status'          => 'Posted',
                'created_by'      => $request->user()?->id,
                'institution_id'  => $salary->employee->institution_id,
                'branch_id'       => $salary->employee->branch_id,
            ]);

            JournalEntryLine::create([
                'journal_id' => $je->id,
                'coa_id'     => $expenseCoa->id,
                'debit'      => $salary->gross_pay,
                'credit'     => 0,
                'memo'       => 'Gross salary',
            ]);

            foreach ($deductions as $d) {
                $coa = $d->payhead?->coa_id ?? Coa::where('code', '2000')->value('id');
                JournalEntryLine::create([
                    'journal_id' => $je->id,
                    'coa_id'     => $coa,
                    'debit'      => 0,
                    'credit'     => $d->amount,
                    'memo'       => $d->payhead_name,
                ]);
            }

            JournalEntryLine::create([
                'journal_id' => $je->id,
                'coa_id'     => $bankCoa->id,
                'debit'      => 0,
                'credit'     => $salary->net_pay,
                'memo'       => 'Net salary paid',
            ]);

            foreach ($statutoryDeductions as $sd) {
                $statCoa = $sd->payhead?->coa_id ?? Coa::where('code', '2300')->value('id');
                JournalEntryLine::create([
                    'journal_id' => $je->id,
                    'coa_id'     => $expenseCoa->id,
                    'debit'      => $sd->amount,
                    'credit'     => 0,
                    'memo'       => 'Employer statutory: ' . $sd->payhead_name,
                ]);
                JournalEntryLine::create([
                    'journal_id' => $je->id,
                    'coa_id'     => $statCoa,
                    'debit'      => 0,
                    'credit'     => $sd->amount,
                    'memo'       => 'Employer statutory payable: ' . $sd->payhead_name,
                ]);
            }

            $salary->update([
                'status'       => 'Approved',
                'approved_by'  => $request->user()?->id,
                'approved_at'  => now(),
                'journal_id'   => $je->id,
            ]);

            return $je;
        });

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with('success', 'Salary approved and posted to accounting (JE ' . $journal->journal_no . ').');
    }

    public function salaryPaid(Request $request, PayrollSalary $salary)
    {
        $request->validate(['payment_mode' => ['nullable', 'string', 'max:40']]);

        $salary->update([
            'status'       => 'Paid',
            'payment_date' => today(),
            'payment_mode' => $request->input('payment_mode', 'Bank'),
        ]);

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with('success', 'Salary marked as Paid for ' . $salary->employee->full_name . '.');
    }

    public function salaryCancel(Request $request, PayrollSalary $salary)
    {
        if ($salary->status === 'Draft') {
            $salary->update(['status' => 'Cancelled']);
            $msg = 'Salary cancelled for ' . $salary->employee->full_name . '.';
        } else {
            $msg = 'Only draft salaries can be cancelled.';
        }

        return redirect()->route('payroll.index', ['month' => $salary->payroll_month])
            ->with($salary->status === 'Cancelled' ? 'success' : 'error', $msg);
    }

    public function payslip(PayrollSalary $salary)
    {
        return view('payroll.payslip', [
            'salary' => $salary->load(['employee', 'breakdowns.payhead', 'run']),
        ]);
    }

    public function leaves()
    {
        return view('payroll.leaves', [
            'leaves'    => PayrollLeave::with(['employee', 'approver'])->latest('id')->paginate(25),
            'employees' => PayrollEmployee::where('status', 'Active')->orderBy('first_name')->get(),
        ]);
    }

    public function leaveStore(Request $request)
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:payroll_employees,id'],
            'leave_type'  => ['required', 'string', 'max:60'],
            'leave_from'  => ['required', 'date'],
            'leave_to'    => ['required', 'date', 'after_or_equal:leave_from'],
            'reason'      => ['nullable', 'string'],
        ]);

        $days = Carbon::parse($data['leave_from'])->diffInDays(Carbon::parse($data['leave_to'])) + 1;

        PayrollLeave::create(array_merge($data, [
            'total_days'      => $days,
            'status'          => 'Pending',
            'created_by'      => $request->user()?->id,
        ]));

        return redirect()->route('payroll.leaves')->with('success', 'Leave request submitted (' . $days . ' day/s).');
    }

    public function leaveApprove(Request $request, PayrollLeave $leave)
    {
        if ($leave->status !== 'Pending') {
            return back()->withErrors(['general' => 'Only pending leaves can be approved.']);
        }

        $leave->update([
            'status'      => 'Approved',
            'approved_by' => $request->user()?->id,
            'approved_at' => now(),
        ]);

        return back()->with('success', 'Leave approved for ' . $leave->employee->full_name . '.');
    }

    public function leaveReject(Request $request, PayrollLeave $leave)
    {
        if ($leave->status === 'Pending') {
            $leave->update([
                'status'      => 'Rejected',
                'approved_by' => $request->user()?->id,
                'approved_at' => now(),
            ]);
        }

        return back()->with('success', 'Leave rejected.');
    }
}