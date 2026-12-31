@extends('layouts.app')

@section('title', 'Premium register - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Premium register" :subtitle="$period->label()"><x-slot:actions><a href="{{ route('ins.reports.premium', $period->query() + ['export' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> CSV</a></x-slot:actions></x-page-head>
<x-period-filter :period="$period" route="ins.reports.premium" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-money" label="Premium" :value="Money::short($totals->premium)" :hint2="number_format($totals->number).' notes'" />
    <x-stat-card icon="ph-bank" label="VAT" :value="Money::short($totals->vat)" hint2="On premium in this time" />
    <x-stat-card icon="ph-receipt" label="Levy and stamp duty" :value="Money::short($totals->levy)" hint2="On premium in this time" />
    <x-stat-card icon="ph-hand-coins" label="Commission" :value="Money::short($totals->commission)" :hint2="\App\Support\Money::share($totals->commission, $totals->premium, 'of premium')" />
</div>
<section class="card"><x-list-tools :rows="$rows" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Date</th><th>Note</th><th>Policy</th><th>Customer</th><th class="text-right">Premium</th><th class="text-right">Taxes</th><th class="text-right">Total</th><th class="text-right">Commission</th></tr></thead>
    <tbody>@forelse($rows as $row)<tr><td>{{ $row->booked_on->format('d M Y') }}</td><td>{{ $row->note_no }}<span class="block text-xs text-gray-600">{{ $row->type }}</span></td><td><a href="{{ route('ins.policies.show', $row->policy) }}" class="font-medium hover:underline">{{ $row->policy->policy_no }}</a><span class="block text-xs text-gray-600">{{ $row->policy->product->name }}</span></td><td><x-person :of="$row->policy->customer" /></td><td class="text-right tabular-nums">{{ number_format($row->premium) }}</td><td class="text-right tabular-nums">{{ number_format($row->total - $row->premium) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->total) }}</td><td class="text-right tabular-nums">{{ number_format($row->commission) }}</td></tr>
    @empty<tr><td colspan="8"><x-empty icon="ph-notebook" title="Nothing in this period" /></td></tr>@endforelse</tbody>
</table></div>@if($rows->hasPages())<div class="p-4">{{ $rows->links() }}</div>@endif</section>
@endsection
