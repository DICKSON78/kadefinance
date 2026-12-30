@extends('layouts.app')
@section('title', 'Tax on interest - FedhaDesk')
@section('content')
@php
    $owed = $months->sum('owed');
    $next = $months->where('owed', '>', 0)->sortBy('due')->first();
@endphp
<x-page-head title="Tax on interest" subtitle="Kept back when savers earn interest, handed to the revenue authority by the 7th of the next month"><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('taxRate')"><i class="ph ph-percent"></i> Set the rate</button></x-slot:actions></x-page-head>
@if($rate <= 0)<div class="notice notice-warning mb-4"><i class="ph ph-warning"></i><span>No tax is kept back now. Tanzania asks {{ \App\Services\InterestTaxes::LAW }}% on interest paid to residents and non-residents.</span></div>@endif
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-percent" label="Kept back" value="{{ $rate }}%" hint2="Of interest paid to savers" />
    <x-stat-card icon="ph-scales" label="To hand over" value="TZS {{ number_format($owed) }}" hint2="Kept back, not paid yet" />
    <x-stat-card icon="ph-check-circle" label="Paid to TRA this year" value="TZS {{ number_format($paidThisYear) }}" :hint2="'Since January '.today()->year" />
    <x-stat-card icon="ph-calendar-check" label="Next due" :value="$next ? $next['due']->format('d M Y') : 'Nothing'" hint2="Day to hand it over" />
</div>
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">By month</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Month</th><th class="text-right">Savers</th><th class="text-right">Interest</th><th class="text-right">Tax</th><th>Due</th><th></th></tr></thead><tbody>
    @forelse($months as $month)
        <tr><td class="font-medium">{{ $month['due']->subMonth()->format('F Y') }}</td><td class="text-right tabular-nums">{{ number_format($month['savers']) }}</td><td class="text-right tabular-nums">{{ number_format($month['interest']) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($month['tax']) }}</td>
            <td>@if($month['owed'] <= 0)<span class="badge badge-green">Handed over</span>@else<span class="{{ $month['due']->isPast() ? 'text-red-700' : '' }}">{{ $month['due']->format('d M Y') }}</span>@endif</td>
            <td><div class="flex justify-end gap-2"><a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ route('savings.interest_tax.csv', $month['month']) }}"><i class="ph ph-download-simple"></i> List</a>@if($month['owed'] > 0)<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="document.getElementById('taxMonth').value = '{{ $month['month'] }}'; document.getElementById('taxOwed').textContent = 'TZS {{ number_format($month['owed']) }}'; openModal('payTax')">Hand over</button>@endif</div></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-scales" title="No tax kept back yet" /></td></tr>@endforelse</tbody></table></div></section>
@if($payments->isNotEmpty())<section class="card"><div class="card-header"><h2 class="font-semibold">Handed over</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Paid on</th><th>For</th><th>Reference</th><th class="text-right">Amount</th></tr></thead><tbody>@foreach($payments as $payment)<tr><td>{{ $payment->paid_on->format('d M Y') }}</td><td>{{ $payment->month }}</td><td>{{ $payment->reference ?? '—' }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($payment->amount) }}</td></tr>@endforeach</tbody></table></div></section>@endif
<x-modal id="taxRate" icon="ph-percent" title="Tax kept back from interest" subtitle="Clients without tax are marked on their own page"><form method="POST" action="{{ route('savings.interest_tax.rate') }}" class="space-y-4">@csrf
    <x-field label="Rate (%)" name="rate" required :error="$errors->first('rate')"><x-form.input type="number" id="tax_rate" name="rate" min="0" max="50" step="any" value="{{ old('rate', $rate ?: \App\Services\InterestTaxes::LAW) }}" required /></x-field>
    @include('insurer._buttons', ['modal' => 'taxRate', 'label' => 'Save'])</form></x-modal>
<x-modal id="payTax" icon="ph-scales" title="Hand over the tax"><form method="POST" action="{{ route('savings.interest_tax.pay') }}" class="space-y-4">@csrf<input type="hidden" name="month" id="taxMonth">
    <p class="text-sm">Amount: <strong id="taxOwed"></strong></p>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Paid from" name="payment_method" required><x-form.select id="tax_method" name="payment_method"><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option><option value="Cash">Cash</option></x-form.select></x-field><x-field label="Paid on" name="paid_on" required><x-form.input type="date" id="tax_paid_on" name="paid_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field></div>
    <x-field label="Reference" name="reference" hint="The control number"><x-form.input id="tax_reference" name="reference" maxlength="100" /></x-field>
    @include('insurer._buttons', ['modal' => 'payTax', 'label' => 'Record'])</form></x-modal>
@endsection
