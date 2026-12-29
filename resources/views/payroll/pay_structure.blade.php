@extends('layouts.app')

@section('title', 'Pay Structure - ' . $employee->full_name . ' - FedhaDesk')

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
        <a href="{{ route('hr.staff.show', $employee) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6">
    <div class="card md:col-span-2">
        <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Assigned Payheads</h3></div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr><th>Payhead</th><th class="text-right">Amount</th><th>From</th><th>To</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse($assigns as $assign)
                    <tr>
                        <td class="font-semibold text-gray-900">{{ $assign->payhead?->name }}
                            <span class="block text-xs text-gray-600 font-normal">{{ $assign->payhead?->type }}</span>
                        </td>
                        <td class="text-right whitespace-nowrap">{{ $assign->amount > 0 ? number_format($assign->amount) : 'By its rule' }}</td>
                        <td class="text-sm text-gray-600 whitespace-nowrap">{{ $assign->effective_from?->format('d M Y') }}</td>
                        <td class="text-sm text-gray-600 whitespace-nowrap">{{ $assign->effective_to?->format('d M Y') ?? 'Goes on' }}</td>
                        <td class="text-right">
                            @if($assign->is_active && ($assign->effective_to === null || $assign->effective_to->gte(today())))
                                <form method="POST" action="{{ route('payroll.pay_structure.stop', [$employee, $assign]) }}" class="flex justify-end gap-1.5" data-confirm="Stop {{ $assign->payhead?->name }}?">@csrf
                                    <x-form.input type="date" name="effective_to" value="{{ ($assign->effective_to ?? today()->endOfMonth())->toDateString() }}" class="!py-1 !text-xs w-36" aria-label="Last day of {{ $assign->payhead?->name }}" />
                                    <button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Stop</button></form>
                            @else<span class="badge badge-gray">Ended</span>@endif
                        </td>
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
                    <label class="form-label">Amount (TZS)</label>
                    <x-form.input type="number" step="0.01" min="0" name="amount" placeholder="0.00"/>
                    <p class="text-xs text-gray-400 mt-1">Leave empty to use the payhead’s own amount or percentage.</p>
                </div>
                <div>
                    <label class="form-label">Effective From</label>
                    <x-form.input type="date" name="effective_from" value="{{ old('effective_from', today()->format('Y-m-d')) }}"/>
                </div>
                <div>
                    <label class="form-label">Until, if it ends</label>
                    <x-form.input type="date" name="effective_to" value="{{ old('effective_to') }}"/>
                </div>
            </div>
            <div class="px-5 pb-5">
                <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="ph ph-plus"></i> Assign</button>
            </div>
        </form>
    </div>
</div>
@endsection