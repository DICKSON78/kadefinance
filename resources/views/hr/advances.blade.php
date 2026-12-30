@extends('layouts.app')

@section('title', 'Salary advances - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'hr'])

<div x-data="{ row: {}, open(modal, row) { this.row = row; openModal(modal); } }">
    <x-page-head title="Salary advances" subtitle="Money lent to employees and taken back from their salaries">
        <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('advanceForm')"><i class="ph ph-plus"></i> New advance</button></x-slot:actions>
    </x-page-head>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <x-stat-card icon="ph-hourglass-medium" label="Waiting" :value="number_format($totals['waiting'])" hint2="Asked, not answered" />
        <x-stat-card icon="ph-hand-deposit" label="Being repaid" :value="number_format($totals['active'])" hint2="Taken from salaries" />
        <x-stat-card icon="ph-money" label="Lent in all" :value="Money::short($totals['lent'])" hint2="Since the start" />
        <x-stat-card icon="ph-clock" label="Still owed" :value="Money::short($totals['owed'])" :hint2="\App\Support\Money::share($totals['owed'], $totals['lent'], 'of what was lent')" />
    </div>

    <div class="flex gap-2 mb-4 overflow-x-auto pb-1">
        @foreach(['' => 'All', 'Pending' => 'Waiting', 'Active' => 'Being repaid', 'Repaid' => 'Repaid', 'Rejected' => 'Rejected'] as $value => $label)
            <a href="{{ route('hr.advances', array_filter(['status' => $value])) }}" class="kade-chip {{ (string) $status === $value ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    <section class="card">
        <x-list-tools :rows="$advances" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Employee</th><th class="text-right">Amount</th><th class="text-right">Each month</th><th>From</th><th class="text-right">Still owed</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($advances as $advance)
                        @php $data = ['name' => $advance->employee?->full_name, 'amount' => (float) $advance->amount, 'left' => $advance->status === 'Active' ? $advance->notYetTaken() : 0]; @endphp
                        <tr>
                            <td><a href="{{ route('hr.staff.show', $advance->employee_id) }}#advances" class="font-medium hover:underline" style="color:#4E5186;">{{ $advance->employee?->full_name }}</a><span class="block text-xs text-gray-600">{{ $advance->reason }}</span></td>
                            <td class="text-right tabular-nums">{{ number_format($advance->amount) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($advance->installment()) }}</td>
                            <td>{{ $advance->first_month }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ $advance->status === 'Active' ? number_format($advance->balance()) : '' }}</td>
                            <td><span class="badge badge-{{ ['Pending' => 'amber', 'Active' => 'blue', 'Repaid' => 'green', 'Rejected' => 'red'][$advance->status] ?? 'gray' }}">{{ $advance->status === 'Active' ? 'Being repaid' : $advance->status }}</span>@if($advance->decision_note)<span class="block text-xs text-gray-600">{{ $advance->decision_note }}</span>@endif</td>
                            <td><div class="flex justify-end gap-1.5">
                                @if($advance->status === 'Pending')
                                    <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" @click="open('payOut', @js($data + ['url' => route('hr.advances.approve', $advance)]))">Pay out</button>
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="open('rejectAdvance', @js($data + ['url' => route('hr.advances.reject', $advance)]))">Reject</button>
                                    <x-record-actions kind="advance" :record="$advance" />
                                @elseif($data['left'] > 0)
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="open('payBack', @js($data + ['url' => route('hr.advances.pay', $advance)]))">Receive cash</button>
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty icon="ph-hand-deposit" title="No advances here" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($advances->hasPages())<div class="p-4">{{ $advances->links() }}</div>@endif
    </section>

    @foreach(['payOut' => ['Pay out advance', 'Pay out'], 'payBack' => ['Receive repayment', 'Receive']] as $modal => [$title, $button])
        <x-modal :id="$modal" icon="ph-hand-deposit" :title="$title">
            <form method="POST" :action="row.url" class="space-y-4">
                @csrf
                <p class="text-sm"><strong x-text="row.name"></strong>@if($modal === 'payOut'), TZS <span x-text="Number(row.amount).toLocaleString()"></span>@endif</p>
                <div class="grid sm:grid-cols-2 gap-4">
                    @if($modal === 'payBack')<div class="sm:col-span-2"><label class="form-label" for="b_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="b_amount" name="amount" min="1" step="0.01" ::max="row.left" ::value="row.left" required /></div>@endif
                    <div><label class="form-label" for="{{ $modal }}_date">Date <span class="req">*</span></label><x-form.input type="date" id="{{ $modal }}_date" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></div>
                    <div><label class="form-label" for="{{ $modal }}_method">{{ $modal === 'payOut' ? 'Paid from' : 'Received in' }} <span class="req">*</span></label><x-form.select id="{{ $modal }}_method" name="payment_method" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
                </div>
                <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('{{ $modal }}')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">{{ $button }}</button></div>
            </form>
        </x-modal>
    @endforeach

    <x-modal id="rejectAdvance" icon="ph-x-circle" title="Reject advance">
        <form method="POST" :action="row.url" class="space-y-4">
            @csrf
            <div><label class="form-label" for="x_note">Reason for <span x-text="row.name"></span> <span class="req">*</span></label><x-form.input id="x_note" name="decision_note" maxlength="255" required /></div>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('rejectAdvance')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Reject</button></div>
        </form>
    </x-modal>
</div>

<x-modal id="advanceForm" icon="ph-hand-deposit" title="New advance" size="lg">
    <form method="POST" action="{{ route('hr.advances.store') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="a_employee">Employee <span class="req">*</span></label><x-form.select id="a_employee" name="employee_id" required><option value="">Choose</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>{{ $employee->full_name }}</option>@endforeach</x-form.select></div>
        @include('hr._advance_fields', ['prefix' => 'a', 'agreement' => 'The employee agreed in writing to have this taken from the salary.'])
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('advanceForm')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
    </form>
</x-modal>
@endsection
