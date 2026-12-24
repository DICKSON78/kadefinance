@extends('layouts.app')

@section('title', 'Employee - ' . $employee->full_name . ' - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-user"></i></div>
        <div>
            <h1>{{ $employee->full_name }}</h1>
            <p class="subtitle">
                <span class="font-mono text-xs">{{ $employee->emp_no }}</span>
                @if($employee->designation) · {{ $employee->designation }} @endif
                @if($employee->department) · {{ $employee->department }} @endif
            </p>
        </div>
    </div>
    <div class="page-header-right">
        <span class="badge badge-{{ $employee->status === 'Active' ? 'green' : 'gray' }} mr-2">{{ $employee->status }}</span>
        <a href="{{ route('payroll.pay_structure', $employee) }}" class="kade-btn kade-btn-primary"><i class="ph ph-gear-six"></i> Pay Structure</a>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
    <div class="card md:col-span-2">
        <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Details & Edit</h3></div>
        <form method="POST" action="{{ route('payroll.employees.store') }}">
            @csrf
            <input type="hidden" name="id" value="{{ $employee->id }}">
            <div class="card-body grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label class="form-label">Emp No</label>
                    <x-form.input type="text" name="emp_no" value="{{ $employee->emp_no }}" required/>
                </div>
                <div>
                    <label class="form-label">Linked User</label>
                    <x-form.select name="user_id">
                        <option value="">— None —</option>
                        @foreach(\App\Models\User::orderBy('name')->get() as $user)
                        <option value="{{ $user->id }}" @selected($employee->user_id === $user->id)>{{ $user->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">First Name</label>
                    <x-form.input type="text" name="first_name" value="{{ $employee->first_name }}" required/>
                </div>
                <div>
                    <label class="form-label">Last Name</label>
                    <x-form.input type="text" name="last_name" value="{{ $employee->last_name }}"/>
                </div>
                <div>
                    <label class="form-label">Gender</label>
                    <x-form.select name="gender">
                        <option value="">—</option>
                        <option value="Male" @selected($employee->gender==='Male')>Male</option>
                        <option value="Female" @selected($employee->gender==='Female')>Female</option>
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">Phone</label>
                    <x-form.input type="text" name="phone" value="{{ $employee->phone }}"/>
                </div>
                <div>
                    <label class="form-label">Email</label>
                    <x-form.input type="text" name="email" value="{{ $employee->email }}"/>
                </div>
                <div>
                    <label class="form-label">Designation</label>
                    <x-form.input type="text" name="designation" value="{{ $employee->designation }}"/>
                </div>
                <div>
                    <label class="form-label">Department</label>
                    <x-form.input type="text" name="department" value="{{ $employee->department }}"/>
                </div>
                <div>
                    <label class="form-label">Branch</label>
                    <x-form.select name="branch_id">
                        <option value="">—</option>
                        @foreach(\App\Models\Branch::orderBy('name')->get() as $branch)
                        <option value="{{ $branch->id }}" @selected($employee->branch_id === $branch->id)>{{ $branch->name }}</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">Bank Name</label>
                    <x-form.input type="text" name="bank_name" value="{{ $employee->bank_name }}"/>
                </div>
                <div>
                    <label class="form-label">Bank Account No</label>
                    <x-form.input type="text" name="bank_account_no" value="{{ $employee->bank_account_no }}"/>
                </div>
                <div>
                    <label class="form-label">Basic Salary (TZS)</label>
                    <x-form.input type="number" step="0.01" name="basic_salary" value="{{ $employee->basic_salary }}"/>
                </div>
                <div>
                    <label class="form-label">Joining Date</label>
                    <x-form.input type="date" name="joining_date" value="{{ optional($employee->joining_date)->format('Y-m-d') }}"/>
                </div>
                <div>
                    <label class="form-label">Exit Date</label>
                    <x-form.input type="date" name="exit_date" value="{{ optional($employee->exit_date)->format('Y-m-d') }}"/>
                </div>
            </div>
            <div class="card-footer flex justify-end">
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Changes</button>
            </div>
        </form>
    </div>

    <div class="space-y-6">
        <div class="card">
            <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Salary Snapshot</h3></div>
            <div class="card-body space-y-3">
                <div class="flex justify-between">
                    <span class="text-gray-500 text-sm">Basic</span>
                    <span class="font-semibold" style="color:#2F5D5B;">TZS {{ number_format($employee->basic_salary) }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500 text-sm">Salaries Processed</span>
                    <span class="font-semibold">{{ $salaries->count() }}</span>
                </div>
                @php $last = $salaries->first(); @endphp
                @if($last)
                <div class="flex justify-between">
                    <span class="text-gray-500 text-sm">Last Month</span>
                    <span class="font-semibold">{{ $last->payroll_month }}</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-gray-500 text-sm">Last Net Pay</span>
                    <span class="font-semibold" style="color:#2F5D5B;">TZS {{ number_format($last->net_pay) }}</span>
                </div>
                @endif
            </div>
        </div>

        <div class="card">
            <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Latest Leaves</h3></div>
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead><tr><th>Type</th><th>Days</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($leaves as $leave)
                        <tr>
                            <td class="text-sm">{{ $leave->leave_type }}</td>
                            <td class="text-sm">{{ $leave->total_days }}</td>
                            <td><span class="badge badge-{{ $leave->status === 'Approved' ? 'green' : ($leave->status === 'Pending' ? 'amber' : 'gray') }}">{{ $leave->status }}</span></td>
                        </tr>
                        @empty
                        <tr><td colspan="3" class="text-center py-4 text-gray-400">No leaves.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Payheads assignment -->
<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900"><i class="ph ph-gear-six text-sm mr-1" style="color:#2F5D5B;"></i> Assigned Payheads</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr><th>Payhead</th><th>Type</th><th class="text-right">Amount</th><th>Effective</th><th>Active</th></tr>
            </thead>
            <tbody>
                @forelse($assigns as $assign)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $assign->payhead?->name }}
                        <span class="block text-xs text-gray-400 font-normal">{{ $assign->payhead?->code }}</span>
                    </td>
                    <td><span class="badge badge-{{ $assign->payhead?->type === 'Earning' ? 'green' : 'amber' }}">{{ $assign->payhead?->type }}</span></td>
                    <td class="text-right">TZS {{ number_format($assign->amount) }}</td>
                    <td class="text-sm text-gray-500">{{ $assign->effective_from?->format('d M Y') }}</td>
                    <td>
                        <span class="badge badge-{{ $assign->is_active ? 'green' : 'gray' }}">{{ $assign->is_active ? 'Active' : 'Inactive' }}</span>
                    </td>
                </tr>
                @empty
                <tr><td colspan="5" class="text-center py-8 text-gray-400">No payheads assigned. <a href="{{ route('payroll.pay_structure', $employee) }}" class="kade-link">Assign payheads</a>.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<!-- Salary history -->
<div class="card">
    <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Salary History</h3></div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr><th>Month</th><th class="text-right">Gross</th><th class="text-right">Deductions</th><th class="text-right">Net Pay</th><th>Status</th><th class="text-right">Payslip</th></tr>
            </thead>
            <tbody>
                @forelse($salaries as $salary)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $salary->payroll_month }}</td>
                    <td class="text-right">TZS {{ number_format($salary->gross_pay) }}</td>
                    <td class="text-right">TZS {{ number_format($salary->total_deductions) }}</td>
                    <td class="text-right font-semibold" style="color:#2F5D5B;">TZS {{ number_format($salary->net_pay) }}</td>
                    <td><span class="badge badge-{{ $salary->status === 'Paid' ? 'green' : ($salary->status === 'Draft' ? 'amber' : ($salary->status === 'Approved' ? 'blue' : 'gray')) }}">{{ $salary->status }}</span></td>
                    <td class="text-right">
                        <a href="{{ route('payroll.payslip', $salary) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-text"></i></a>
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center py-8 text-gray-400">No salaries processed yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection