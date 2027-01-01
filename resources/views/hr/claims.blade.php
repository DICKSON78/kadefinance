@extends('layouts.app')

@section('title', 'Expense claims - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'hr'])

<div x-data="{ row: {}, open(modal, row) { this.row = row; openModal(modal); } }">
    <x-page-head title="Expense claims" subtitle="Money employees spent for the office and ask back">
        <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('claimForm')"><i class="ph ph-plus"></i> New claim</button></x-slot:actions>
    </x-page-head>

    <x-stat-cards :cards="[
        ['ph-hourglass-medium', 'Waiting', number_format($totals['waiting']), 'Asked, not answered'],
        ['ph-hand-coins', 'Owed to employees', Money::short($totals['owed']), 'If all are accepted'],
        ['ph-check-circle', 'Paid back this year', Money::short($totals['year']), 'Written in the books as expenses'],
        ['ph-x-circle', 'Rejected', number_format($totals['rejected']), 'Since the start'],
    ]" />

    <div class="flex gap-2 mb-4 overflow-x-auto pb-1">
        @foreach(['' => 'All', 'Pending' => 'Waiting', 'Paid' => 'Paid back', 'Rejected' => 'Rejected'] as $value => $label)
            <a href="{{ route('hr.claims', array_filter(['status' => $value])) }}" class="kade-chip {{ (string) $status === $value ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>

    <section class="card">
        <x-list-tools :rows="$claims" /><div class="overflow-x-auto">
            <table class="kade-table">
                <thead><tr><th>Employee</th><th>What for</th><th>Date</th><th class="text-right">Amount (TZS)</th><th>Receipt</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($claims as $claim)
                        @php $data = ['name' => $claim->employee?->full_name, 'what' => $claim->description, 'amount' => $claim->amount]; @endphp
                        <tr>
                            <td><x-person :of="$claim->employee" :href="route('hr.staff.show', $claim->employee_id)" /></td>
                            <td>{{ $claim->description }}</td>
                            <td class="whitespace-nowrap">{{ $claim->spent_on->format('d M Y') }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($claim->amount) }}</td>
                            <td>@include('hr._receipt')</td>
                            <td>@include('hr._claim_status')</td>
                            <td><div class="flex justify-end gap-1.5">
                                @if($claim->status === 'Pending')
                                    <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" @click="open('payClaim', @js($data + ['url' => route('hr.claims.pay', $claim)]))">Pay back</button>
                                    <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="askReason('rejectClaim', @js(route('hr.claims.reject', $claim)), @js($data['name'].', TZS '.number_format($claim->amount)))">Reject</button>
                                    <x-record-actions kind="staff-claim" :record="$claim" />
                                @endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty icon="ph-receipt" title="No claims here" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($claims->hasPages())<div class="p-4">{{ $claims->links() }}</div>@endif
    </section>

    <x-modal id="payClaim" icon="ph-hand-coins" title="Pay back" subtitle="Written in the books as an expense" size="lg">
        <form method="POST" :action="row.url" class="space-y-4">
            @csrf
            <p class="text-sm"><strong x-text="row.name"></strong>, TZS <span x-text="Number(row.amount).toLocaleString()"></span>, <span x-text="row.what"></span></p>
            <div class="grid sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2"><x-field label="Kind of cost" name="c_coa" required><x-form.select id="c_coa" name="coa_id" required><option value="">Choose</option>@foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->code }} {{ $account->name }}</option>@endforeach</x-form.select></x-field></div>
                <x-field label="Date" name="c_date" required><x-form.input type="date" id="c_date" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>
                <x-field label="Paid from" name="c_method" required><x-form.select id="c_method" name="payment_method" required>@foreach(\App\Support\MoneyPlaces::METHODS as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</x-form.select></x-field>
                <div class="sm:col-span-2"><x-field label="Reference" name="c_ref"><x-form.input id="c_ref" name="reference_no" maxlength="100" /></x-field></div>
            </div>
            @include('insurer._buttons', ['modal' => 'payClaim', 'label' => 'Pay back'])
        </form>
    </x-modal>
</div>

<x-reason-form id="rejectClaim" title="Reject the claim" subtitle="The employee is told" label="Reject" />
<x-modal id="claimForm" icon="ph-receipt" title="New claim" size="lg">
    <form method="POST" action="{{ route('hr.claims.store') }}" enctype="multipart/form-data" class="space-y-4">
        @csrf
        <x-field label="Employee" name="n_employee" required><x-form.select id="n_employee" name="employee_id" required><option value="">Choose</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>{{ $employee->full_name }}</option>@endforeach</x-form.select></x-field>
        @include('hr._claim_fields', ['prefix' => 'n'])
        @include('insurer._buttons', ['modal' => 'claimForm', 'label' => 'Save'])
    </form>
</x-modal>
@endsection
