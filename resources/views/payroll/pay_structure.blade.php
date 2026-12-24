@extends('layouts.app')

@section('title', 'Pay Structure - ' . $employee->full_name . ' - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon"><i class="ph ph-gear-six"></i></div>
        <div>
            <h1>Pay Structure</h1>
            <p class="subtitle">{{ $employee->full_name }} · <span class="font-mono text-xs">{{ $employee->emp_no }}</span></p>
        </div>
    </div>
    <div class="page-header-right">
        <a href="{{ route('payroll.employees.show', $employee) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    <div class="card md:col-span-2">
        <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Assigned Payheads</h3></div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr><th>Payhead</th><th>Type</th><th class="text-right">Amount</th><th>Effective</th><th>Status</th></tr>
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
                        <td><span class="badge badge-{{ $assign->is_active ? 'green' : 'gray' }}">{{ $assign->is_active ? 'Active' : 'Inactive' }}</span></td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="text-center py-8 text-gray-400">No payheads assigned yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Assign Payhead</h3></div>
        <form method="POST" action="{{ route('payroll.pay_structure.store', $employee) }}">
            @csrf
            <div class="card-body space-y-4">
                <div>
                    <label class="form-label">Payhead *</label>
                    <x-form.select name="payhead_id" required>
                        <option value="">— Select payhead —</option>
                        @foreach($payheads as $payhead)
                        <option value="{{ $payhead->id }}">{{ $payhead->name }} ({{ $payhead->type === 'Earning' ? '+' : '−' }})</option>
                        @endforeach
                    </x-form.select>
                </div>
                <div>
                    <label class="form-label">Amount (TZS) *</label>
                    <x-form.input type="number" step="0.01" min="0" name="amount" placeholder="0.00" required/>
                    <p class="text-xs text-gray-400 mt-1">For percentage payheads this is the base amount.</p>
                </div>
                <div>
                    <label class="form-label">Effective From</label>
                    <x-form.input type="date" name="effective_from" value="{{ old('effective_from', today()->format('Y-m-d')) }}"/>
                </div>
            </div>
            <div class="card-footer">
                <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="ph ph-plus"></i> Assign</button>
            </div>
        </form>
    </div>
</div>
@endsection