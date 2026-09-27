@extends('layouts.app')

@section('title', 'Payroll Leaves - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'payroll'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="fas fa-calendar-minus"></i></div>
        <div>
            <h1>Payroll Leaves</h1>
            <p class="subtitle">Approve leaves to reduce payable days (Loss of Pay) during payroll runs</p>
        </div>
    </div>
</div>

<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">New Leave Request</h3>
    </div>
    <form method="POST" action="{{ route('payroll.leaves.store') }}">
        @csrf
        <div class="card-body grid grid-cols-1 md:grid-cols-5 gap-4">
            <div>
                <label class="form-label">Employee *</label>
                <x-form.select name="employee_id" required>
                    <option value="">— Select —</option>
                    @foreach($employees as $emp)
                    <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->emp_no }})</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Leave Type *</label>
                <x-form.select name="leave_type" required>
                    <option>Annual</option>
                    <option>Sick</option>
                    <option>Maternity</option>
                    <option>Paternity</option>
                    <option>Study</option>
                    <option>Unpaid</option>
                    <option>Other</option>
                </x-form.select>
            </div>
            <div>
                <label class="form-label">From *</label>
                <x-form.input type="date" name="leave_from" required/>
            </div>
            <div>
                <label class="form-label">To *</label>
                <x-form.input type="date" name="leave_to" required/>
            </div>
            <div class="flex items-end">
                <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-plus"></i> Submit</button>
            </div>
        </div>
        <div class="px-5 pb-4">
            <label class="form-label">Reason</label>
            <x-form.input type="text" name="reason" placeholder="Reason for leave"/>
        </div>
    </form>
</div>

<div class="card">
    <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">All Leave Requests</h3></div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Employee</th>
                    <th>Type</th>
                    <th>From</th>
                    <th>To</th>
                    <th class="text-right">Days</th>
                    <th>Status</th>
                    <th>Approved By</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($leaves as $leave)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $leave->employee?->full_name }}
                        <span class="block text-xs text-gray-400 font-normal">{{ $leave->employee?->emp_no }}</span>
                    </td>
                    <td class="text-gray-600">{{ $leave->leave_type }}</td>
                    <td class="text-sm text-gray-600">{{ $leave->leave_from?->format('d M Y') }}</td>
                    <td class="text-sm text-gray-600">{{ $leave->leave_to?->format('d M Y') }}</td>
                    <td class="text-right font-semibold">{{ $leave->total_days }}</td>
                    <td><span class="badge badge-{{ $leave->status === 'Approved' ? 'green' : ($leave->status === 'Pending' ? 'amber' : 'gray') }}">{{ $leave->status }}</span></td>
                    <td class="text-sm text-gray-600">{{ $leave->approver?->name ?? '—' }}</td>
                    <td>
                        @if($leave->status === 'Pending')
                        <div class="flex items-center justify-end gap-1">
                            <form method="POST" action="{{ route('payroll.leaves.approve', $leave) }}" data-confirm="Approve this leave? It will reduce payable days in payroll.">
                                @csrf
                                <button class="kade-btn kade-btn-primary kade-btn-sm"><i class="fas fa-check"></i> Approve</button>
                            </form>
                            <form method="POST" action="{{ route('payroll.leaves.reject', $leave) }}">
                                @csrf
                                <button class="kade-btn kade-btn-outline kade-btn-sm"><i class="fas fa-times"></i> Reject</button>
                            </form>
                        </div>
                        @else
                        <span class="text-xs text-gray-400">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12">
                        <i class="fas fa-calendar-minus text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No leave requests yet.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="px-5 py-3">{{ $leaves->links() }}</div>
</div>
@endsection