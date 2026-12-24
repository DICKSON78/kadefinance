@extends('layouts.app')

@section('title', 'Insurance performance - FedhaDesk')

@section('content')
@php
    use App\Services\Insurance\Performance;
    use App\Support\Money;
    $ratio = fn ($value) => $value === null ? '—' : $value.'%';
    $tone = fn ($value) => $value === null ? 'gray' : ($value > 100 ? 'red' : ($value > 70 ? 'amber' : 'green'));
@endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Performance" :subtitle="$period->label()"><x-slot:actions><button type="button" onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button></x-slot:actions></x-page-head>
<x-period-filter :period="$period" route="ins.reports" :keep="['by']"><div><label class="form-label" for="by">Split by</label><x-form.select id="by" name="by">@foreach(Performance::SPLITS as $key => $label)<option value="{{ $key }}" @selected($split === $key)>{{ $label }}</option>@endforeach</x-form.select></div></x-period-filter>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-money" label="Premium written" :value="Money::short($totals['written'])" :hint2="Money::short($totals['earned']).' earned'" />
    <x-stat-card icon="ph-first-aid-kit" label="Cost of claims" :value="Money::short($totals['incurred'])" :hint2="number_format($totals['claims']).' claims'" />
    <x-stat-card icon="ph-percent" label="Loss ratio" :value="$ratio($totals['loss_ratio'])" hint2="Claims against earned premium" />
    <x-stat-card icon="ph-share-network" label="After reinsurance" :value="$ratio($totals['net_loss_ratio'])" :hint2="Money::short($totals['recovered']).' from reinsurers'" />
</div>
@if($rows->isNotEmpty())
    <section class="card p-5 mb-4"><h2 class="font-semibold">Earned premium and claims</h2><x-chart class="h-64 mt-4" title="Earned premium and claims" :labels="$rows->keys()" :sets="[['label' => 'Earned premium', 'values' => $rows->pluck('earned'), 'color' => '#6E72A8'], ['label' => 'Claims', 'values' => $rows->pluck('incurred'), 'color' => '#F69872']]" /></section>
@endif
<section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>{{ Performance::SPLITS[$split] }}</th><th class="text-right">Policies</th><th class="text-right">Written</th><th class="text-right">Earned</th><th class="text-right">To reinsurers</th><th class="text-right">Commission</th><th class="text-right">Claims cost</th><th class="text-right">Loss ratio</th><th class="text-right">After reinsurance</th></tr></thead>
    <tbody>@forelse($rows as $name => $row)
        <tr><td class="font-medium">{{ $name }}</td>@foreach(['policies', 'written', 'earned', 'ceded', 'commission', 'incurred'] as $column)<td class="text-right tabular-nums">{{ number_format($row[$column]) }}</td>@endforeach<td class="text-right"><span class="badge badge-{{ $tone($row['loss_ratio']) }}">{{ $ratio($row['loss_ratio']) }}</span></td><td class="text-right tabular-nums">{{ $ratio($row['net_loss_ratio']) }}</td></tr>
    @empty<tr><td colspan="9"><x-empty icon="ph-chart-bar" title="Nothing in this period" /></td></tr>@endforelse
    @if($rows->isNotEmpty())<tr class="font-semibold"><td>Total</td>@foreach(['policies', 'written', 'earned', 'ceded', 'commission', 'incurred'] as $column)<td class="text-right tabular-nums">{{ number_format($totals[$column]) }}</td>@endforeach<td class="text-right">{{ $ratio($totals['loss_ratio']) }}</td><td class="text-right">{{ $ratio($totals['net_loss_ratio']) }}</td></tr>@endif</tbody>
</table></div></section>
<p class="text-sm text-gray-600 mt-3">Premium is earned day by day over the cover. The price of excess of loss treaties is not split here; it is in the accounts.</p>
@endsection
