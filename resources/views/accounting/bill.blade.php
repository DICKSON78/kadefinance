@extends('layouts.app')
@section('title', $bill->bill_no.' - FedhaDesk')
@section('content')
@php
    $isOpen = ! $bill->reversed_at && $bill->left() > 0;
    [$status, $tone] = match (true) { $bill->reversed_at !== null => ['Reversed', 'gray'], ! $isOpen => ['Paid', 'green'], $bill->daysLate() > 0 => [$bill->daysLate().' days late', 'red'], default => ['To be paid', 'amber'] };
    $standing = $bill->payments->whereNull('reversed_at');
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Bill {{ $bill->bill_no }}" :subtitle="$bill->supplier" back="Supplier bills" :backUrl="route('accounting.bills')"><x-slot:actions>
    @if($isOpen && $bill->paid == 0 && ! $bill->loan_id)<button type="button" class="kade-btn kade-btn-outline" onclick="askReason('reverseIt', @js(route('accounting.bills.reverse', $bill)), @js($bill->supplier.', '.$bill->bill_no))"><i class="ph ph-arrow-counter-clockwise"></i> Reverse</button>@endif
    @if($isOpen)<button type="button" class="kade-btn kade-btn-primary" onclick="payBillForm(@js(route('accounting.bills.pay', $bill)), @js($bill->supplier.', '.$bill->bill_no), {{ $bill->left() }}, {{ $bill->withholding_rate }}, {{ $bill->vat_kept_rate }}, {{ $bill->amount > 0 ? $bill->vat / $bill->amount : 0 }})"><i class="ph ph-hand-coins"></i> Pay</button>@endif
</x-slot:actions></x-page-head>
<x-hero icon="ph-file-text" :title="$bill->description" :over="$bill->account?->name" :status="$status" :tone="$tone" :facts="[['ph-storefront', $bill->supplier], ['ph-calendar', 'Dated '.$bill->bill_date->format('d M Y')], ['ph-calendar-check', 'Pay by '.$bill->due_date->format('d M Y')], ['ph-map-pin', $bill->branch?->name], ['ph-hand-coins', $bill->loan?->loan_no]]">@if($bill->vendor)<a href="{{ route('accounting.suppliers.show', $bill->vendor) }}" class="kade-btn kade-btn-outline kade-btn-sm">See the supplier</a>@endif</x-hero>
<x-stat-cards :cards="[
    ['ph-file-text', 'Bill', 'TZS '.number_format($bill->amount), $bill->vat > 0 ? 'With VAT of '.number_format($bill->vat) : 'No VAT in it'],
    ['ph-check-circle', 'Paid', 'TZS '.number_format($bill->paid), $standing->count().' '.Str::plural('payment', $standing->count())],
    ['ph-wallet', 'Left', 'TZS '.number_format($bill->left()), $isOpen ? 'By '.$bill->due_date->format('d M Y') : 'Nothing more to pay'],
    ['ph-scales', 'Tax kept back', 'TZS '.number_format($standing->sum('tax_withheld') + $standing->sum('vat_withheld')), $bill->withholding ? 'At '.$bill->withholding_rate.'% of each payment' : 'None on this bill'],
]" />
@if($bill->reversed_at)<div class="notice notice-warning mb-4"><i class="ph ph-arrow-counter-clockwise"></i><span>Reversed on {{ $bill->reversed_at->format('d M Y') }}: {{ $bill->reversal_reason }}</span></div>@endif
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Payments</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Date</th><th>Paid from</th><th>Reference</th><th class="text-right">Amount</th><th class="text-right">Tax kept back</th><th class="text-right">Handed over</th><th></th></tr></thead><tbody>
    @forelse($bill->payments as $payment)<tr class="{{ $payment->reversed_at ? 'opacity-60' : '' }}"><td>{{ $payment->paid_on->format('d M Y') }}</td><td>{{ str_replace('_', ' ', $payment->payment_method) }}</td><td>{{ $payment->reference_no ?? '—' }}</td><td class="text-right tabular-nums">{{ number_format($payment->amount) }}</td><td class="text-right tabular-nums">{{ number_format($payment->tax_withheld + $payment->vat_withheld) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($payment->handed()) }}</td>
        <td class="text-right">@if($payment->reversed_at)<span class="badge badge-gray" title="{{ $payment->reversal_reason }}">Reversed</span>@else<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="askReason('reverseIt', @js(route('accounting.bills.payment.reverse', $payment)), @js('Payment of TZS '.number_format($payment->amount).' on '.$payment->paid_on->format('d M Y')))">Reverse</button>@endif</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-hand-coins" title="Nothing was paid yet" /></td></tr>@endforelse</tbody></table></div></section>
<div class="grid lg:grid-cols-2 gap-4 items-start">
    @include('accounting._cost_facts', ['of' => $bill])
    @include('partials.documents', ['kind' => 'bill', 'owner' => $bill, 'types' => \App\Models\Document::COST_TYPES, 'canAdd' => true, 'canDelete' => true, 'title' => 'Invoice and papers'])
</div>
@include('accounting._pay_bill')
<x-reason-form id="reverseIt" title="Reverse it" />
@endsection
