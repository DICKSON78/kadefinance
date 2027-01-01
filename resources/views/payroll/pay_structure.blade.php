@extends('layouts.app')

@section('title', 'Pay Structure - ' . $employee->full_name . ' - FedhaDesk')

@section('content')
<x-page-head title="Allowances and deductions" :subtitle="e($employee->full_name.', '.$employee->emp_no)" :backUrl="route('hr.staff.show', $employee).'#pay'">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('givePayhead')"><i class="ph ph-plus"></i> Add</button></x-slot:actions>
</x-page-head>

<section class="card">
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
</section>

<x-modal id="givePayhead" icon="ph-list-plus" title="Add an allowance or a deduction">
    <form method="POST" action="{{ route('payroll.pay_structure.store', $employee) }}" class="space-y-4">@csrf
        <x-field label="Payhead" name="payhead_id" required><x-form.select id="payhead_id" name="payhead_id" required><option value="">Choose</option>@foreach($payheads->groupBy('type') as $type => $list)<optgroup label="{{ $type }}">@foreach($list as $payhead)<option value="{{ $payhead->id }}" @selected(old('payhead_id') == $payhead->id)>{{ $payhead->name }}</option>@endforeach</optgroup>@endforeach</x-form.select></x-field>
        <x-field label="Amount a month (TZS)" name="amount" hint="Leave empty to use the amount or percentage of the payhead"><x-form.input type="number" id="amount" step="0.01" min="0" name="amount" value="{{ old('amount') }}" /></x-field>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="From" name="effective_from"><x-form.input type="date" id="effective_from" name="effective_from" value="{{ old('effective_from', today()->toDateString()) }}" /></x-field>
            <x-field label="Until, if it ends" name="effective_to"><x-form.input type="date" id="effective_to" name="effective_to" value="{{ old('effective_to') }}" /></x-field>
        </div>
        @include('insurer._buttons', ['modal' => 'givePayhead', 'label' => 'Add'])
    </form>
</x-modal>
@endsection
