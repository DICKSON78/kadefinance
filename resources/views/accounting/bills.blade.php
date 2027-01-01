@extends('layouts.app')

@section('title', 'Supplier Bills - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Supplier bills" subtitle="What the office owes, and when it must be paid">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addBill')"><i class="ph ph-plus"></i> Record bill</button></x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-file-text" label="Owed" :value="Money::short($owed)" hint2="To all suppliers" />
    <x-stat-card icon="ph-warning" label="Past due" :value="Money::short($late)" :hint2="\App\Support\Money::share($late, $owed, 'of what is owed')" />
    <x-stat-card icon="ph-calendar-dots" label="Due in 7 days" :value="Money::short($soon)" :hint2="'Until '.today()->addDays(7)->format('d M Y')" />
    <x-stat-card icon="ph-storefront" label="Suppliers waiting" :value="number_format($waiting)" :hint2="$unpaid.' '.Str::plural('bill', $unpaid).' not paid'" />
</div>

<div class="flex flex-wrap items-center gap-2 mb-4">
    @foreach($filters as $key => $label)<a href="{{ route('accounting.bills', array_filter(['show' => $key, 'search' => request('search')])) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach
    <form method="GET" class="flex gap-2 w-full sm:w-auto sm:ml-auto"><input type="hidden" name="show" value="{{ $show }}"><x-form.input name="search" value="{{ request('search') }}" placeholder="Supplier or bill number" aria-label="Search" /><button class="kade-btn kade-btn-primary" aria-label="Search"><i class="ph ph-magnifying-glass"></i></button></form>
</div>

<div class="grid xl:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <section class="card min-w-0">
        <x-list-tools :rows="$bills" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Supplier</th><th>For</th><th>Due</th><th class="text-right">Amount</th><th class="text-right">Left</th><th></th></tr></thead>
                <tbody>
                    @forelse($bills as $bill)
                        <tr class="{{ $bill->reversed_at ? 'opacity-60' : '' }}">
                            <td><a href="{{ route('accounting.bills.show', $bill) }}" class="font-medium hover:underline">{{ $bill->supplier }}</a><span class="block text-xs text-gray-600">{{ $bill->bill_no }}, {{ $bill->bill_date->format('d M Y') }}</span></td>
                            <td class="!whitespace-normal min-w-40">{{ $bill->description }}<span class="block text-xs text-gray-600">{{ implode(', ', array_filter([$bill->account?->name, $bill->branch?->name])) }}</span></td>
                            <td>{{ $bill->due_date->format('d M Y') }}@if($bill->daysLate())<span class="block text-xs text-red-700">{{ $bill->daysLate() }} {{ Str::plural('day', $bill->daysLate()) }} late</span>@endif</td>
                            <td class="text-right tabular-nums">{{ number_format($bill->amount) }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($bill->left()) }}</td>
                            <td class="text-right">
                                @if($bill->reversed_at)<span class="badge badge-gray" title="{{ $bill->reversal_reason }}">Reversed</span>
                                @elseif($bill->left() <= 0)<span class="badge badge-green">Paid {{ $bill->payments->whereNull('reversed_at')->max('paid_on')?->format('d M') }}</span>
                                @else
                                    <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="payBillForm(@js(route('accounting.bills.pay', $bill)), @js($bill->supplier.', '.$bill->bill_no), {{ $bill->left() }}, {{ $bill->withholding_rate }}, {{ $bill->vat_kept_rate }}, {{ $bill->amount > 0 ? $bill->vat / $bill->amount : 0 }})">Pay</button>
                                @endif
                                <x-record-actions kind="supplier-bill" :record="$bill" />
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="ph-file-text" title="No bills here" subtitle="Record a bill when it arrives, and pay it when it falls due." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($bills->hasPages())<div class="px-5 py-4">{{ $bills->links() }}</div>@endif
    </section>
    <section class="card p-5"><h2 class="font-semibold mb-4">Owed by age</h2><x-share-bars :rows="$ages" empty="Nothing is owed." /></section>
</div>

<x-modal id="addBill" icon="ph-file-text" title="Record bill" subtitle="It counts as a cost on the date of the bill" size="lg">
    <x-cost-form :action="route('accounting.bills.store')" :rules="$rules" :vendors="$vendors" modal="addBill" label="Record bill">
        <x-field label="Supplier" name="supplier" required :error="$errors->first('supplier')"><x-form.input id="supplier" name="supplier" list="addBillKnown" maxlength="255" x-model="who" @change="meet()" required /></x-field>
        <x-field label="Bill number" name="bill_no" required :error="$errors->first('bill_no')"><x-form.input id="bill_no" name="bill_no" maxlength="100" value="{{ old('bill_no') }}" required /></x-field>
        <div class="sm:col-span-2"><x-field label="What for" name="description" required><x-form.input id="description" name="description" maxlength="255" value="{{ old('description') }}" required /></x-field></div>
        <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" id="amount" name="amount" min="1" step="0.01" x-model="amount" required /></x-field>
        <x-field label="Account" name="coa_id" required><x-form.select id="coa_id" name="coa_id" required><option value="">Choose an account</option>@foreach($accounts as $account)<option value="{{ $account->id }}" @selected(old('coa_id') == $account->id)>{{ $account->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Bill date" name="bill_date" required><x-form.input type="date" id="bill_date" name="bill_date" max="{{ today()->toDateString() }}" value="{{ old('bill_date', today()->toDateString()) }}" required /></x-field>
        <x-field label="Pay by" name="due_date" required><x-form.input type="date" id="due_date" name="due_date" value="{{ old('due_date', today()->addDays(30)->toDateString()) }}" required /></x-field>
        @if($branches->isNotEmpty())<div class="sm:col-span-2"><x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">Head office</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(old('branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field></div>@endif
    </x-cost-form>
</x-modal>

@include('accounting._pay_bill')
@push('scripts')
<script>
    @if($errors->any() && old('supplier')) openModal('addBill'); @endif
</script>
@endpush
@endsection
