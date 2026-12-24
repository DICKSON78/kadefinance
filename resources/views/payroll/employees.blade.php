@extends('layouts.app')

@section('title', 'Payroll Employees - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'payroll'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-users-three"></i></div>
        <div>
            <h1>Payroll Employees</h1>
            <p class="subtitle"></p>
        </div>
    </div>
    <div class="page-header-right">
        <a href="{{ route('payroll.employees.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Employee
        </a>
    </div>
</div>

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Emp No</th>
                    <th>Employee</th>
                    <th>Designation</th>
                    <th>Department</th>
                    <th>Bank</th>
                    <th class="text-right">Basic Salary</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($employees as $employee)
                <tr>
                    <td class="font-mono text-xs text-gray-500">{{ $employee->emp_no }}</td>
                    <td class="font-semibold text-gray-900">{{ $employee->full_name }}
                        @if($employee->gender)<span class="block text-xs text-gray-400">{{ ucfirst($employee->gender) }}{{ $employee->dob ? ' · ' . $employee->dob->format('Y') : '' }}</span>@endif
                    </td>
                    <td class="text-gray-600">{{ $employee->designation ?? '—' }}</td>
                    <td class="text-gray-600">{{ $employee->department ?? '—' }}</td>
                    <td class="text-gray-600 text-sm">{{ $employee->bank_name ?? '—' }}</td>
                    <td class="text-right font-semibold" style="color:#2F5D5B;">TZS {{ number_format($employee->basic_salary) }}</td>
                    <td><span class="badge badge-{{ $employee->status === 'Active' ? 'green' : 'gray' }}">{{ $employee->status }}</span></td>
                    <td>
                        <div class="flex items-center justify-end gap-1">
                            <a href="{{ route('payroll.employees.show', $employee) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="View"><i class="ph ph-eye"></i></a>
                            <a href="{{ route('payroll.pay_structure', $employee) }}" class="kade-btn kade-btn-outline kade-btn-sm" title="Pay Structure"><i class="ph ph-gear-six"></i></a>
                            <form method="POST" action="{{ route('payroll.employees.toggle', $employee) }}" data-confirm="{{ $employee->status === 'Active' ? 'Deactivate' : 'Activate' }} this employee?">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm" title="{{ $employee->status === 'Active' ? 'Deactivate' : 'Activate' }}">
                                    <i class="ph ph-{{ $employee->status === 'Active' ? 'user-minus' : 'user-check' }}"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12">
                        <i class="ph ph-users-three text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No payroll employees yet. Add your first employee.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection