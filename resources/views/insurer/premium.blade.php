@extends('layouts.app')

@section('title', 'Premium - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Premium" subtitle="What customers owe and what they paid" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="Owed" :value="Money::short($owed)" hint2="By all customers" />
    <x-stat-card icon="ph-warning" label="Late" :value="Money::short($overdue)" :hint2="\App\Support\Money::share($overdue, $owed, 'of what is owed')" />
    <x-stat-card icon="ph-money" label="Received this month" :value="Money::short($receivedThisMonth)" :hint2="today()->format('F Y')" />
    <x-stat-card icon="ph-bank" label="Taxes to hand over" :value="Money::short(array_sum($taxes))" hint2="VAT, levy and stamp duty" />
</div>
<div class="flex gap-2 mb-4 no-print">@foreach(['owed' => 'Owed', 'receipts' => 'Receipts'] as $key => $label)<a href="{{ route('ins.premium', ['tab' => $key]) }}" class="kade-chip {{ $tab === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>

<div class="grid xl:grid-cols-[minmax(0,1fr)_18rem] gap-4 items-start">
@if($tab === 'owed')
    <section class="card min-w-0">
        <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto] gap-3 border-b border-gray-100"><x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Policy, customer or phone" aria-label="Search" /><button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Find</button></form>
        <x-list-tools :rows="$debtors" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
            <thead><tr><th>Policy</th><th>Customer</th><th class="text-right">Owed</th><th class="text-right">Late</th><th></th></tr></thead>
            <tbody>@forelse($debtors as $row)
                <tr><td><a href="{{ route('ins.policies.show', $row['policy']) }}" class="font-medium hover:underline">{{ $row['policy']->policy_no }}</a><span class="block text-xs text-gray-600">{{ $row['policy']->product->name }}</span></td>
                <td>{{ $row['policy']->customer->name }}<span class="block text-xs text-gray-600">{{ $row['policy']->customer->phone }}</span></td>
                <td class="text-right tabular-nums font-semibold">{{ number_format($row['owed']) }}</td>
                <td class="text-right tabular-nums">@if($row['overdue'] > 0)<span class="badge badge-red">{{ number_format($row['overdue']) }}</span>@else — @endif</td>
                <td class="text-right"><a href="{{ route('ins.policies.show', $row['policy']) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
            @empty<tr><td colspan="5"><x-empty icon="ph-check-circle" title="Nobody owes premium" /></td></tr>@endforelse</tbody>
        </table></div>
        @if($debtors->hasPages())<div class="p-4">{{ $debtors->links() }}</div>@endif
    </section>
@else
    <section class="card min-w-0">
        <x-list-tools :rows="$receipts" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
            <thead><tr><th>Receipt</th><th>Customer</th><th>Date</th><th>Method</th><th class="text-right">Amount</th><th></th></tr></thead>
            <tbody>@forelse($receipts as $row)
                <tr class="{{ $row->reversed_at ? 'text-gray-500' : '' }}"><td><a href="{{ route('ins.receipts.show', $row) }}" class="font-medium hover:underline">{{ $row->receipt_no }}</a><span class="block text-xs text-gray-600">{{ $row->policy->policy_no }}</span></td><td>{{ $row->policy->customer->name }}</td><td>{{ $row->received_on->format('d M Y') }}</td><td>{{ str_replace('_', ' ', $row->method) }}<span class="block text-xs text-gray-600">{{ $row->reference }}</span></td><td class="text-right tabular-nums font-semibold">{{ number_format($row->signedAmount()) }}</td><td>@if($row->reversed_at)<span class="badge badge-gray">Reversed</span>@endif</td></tr>
            @empty<tr><td colspan="6"><x-empty icon="ph-money" title="No receipts yet" /></td></tr>@endforelse</tbody>
        </table></div>
        @if($receipts->hasPages())<div class="p-4">{{ $receipts->links() }}</div>@endif
    </section>
@endif
    <aside class="space-y-4">
        <section class="card p-5"><h2 class="font-semibold mb-4">How long it is owed</h2><x-share-bars :rows="$buckets->filter()" empty="Nothing owed." color="#F69872" /></section>
        @if($credits->isNotEmpty())
            <section class="card p-5"><h2 class="font-semibold mb-3">To give back</h2><ul class="space-y-2 text-sm">@foreach($credits as $row)<li class="flex justify-between gap-3"><a href="{{ route('ins.policies.show', $row['policy']) }}" class="hover:underline">{{ $row['policy']->customer->name }}</a><span class="tabular-nums">{{ number_format(-$row['owed']) }}</span></li>@endforeach</ul></section>
        @endif
        <section class="card p-5">
            <h2 class="font-semibold mb-3">Taxes on premium</h2>
            <dl class="space-y-2 text-sm"><div class="flex justify-between"><dt class="text-gray-600">VAT</dt><dd class="tabular-nums">{{ number_format($taxes['VAT paid']) }}</dd></div><div class="flex justify-between"><dt class="text-gray-600">Levy and stamp duty</dt><dd class="tabular-nums">{{ number_format($taxes['Levy paid']) }}</dd></div></dl>
            @can('ins.books')<button type="button" class="kade-btn kade-btn-outline w-full mt-4" onclick="openModal('tax')">Record a payment</button>@endcan
        </section>
    </aside>
</div>
@can('ins.books')
    <x-modal id="tax" icon="ph-bank" title="Taxes handed over"><form method="POST" action="{{ route('ins.taxes.pay') }}" class="space-y-4">@csrf
        <x-field label="Tax" name="tax_type" required><x-form.select id="tax_type" name="type" required><option value="VAT paid">VAT, TZS {{ number_format($taxes['VAT paid']) }} owed</option><option value="Levy paid">Levy and stamp duty, TZS {{ number_format($taxes['Levy paid']) }} owed</option></x-form.select></x-field>
        @include('insurer._money_fields', ['id' => 'tax', 'date' => 'settled_on'])
        @include('insurer._buttons', ['modal' => 'tax', 'label' => 'Save payment'])
    </form></x-modal>
@endcan
@endsection
