@extends('layouts.app')
@section('title', 'Money ahead - FedhaDesk')
@section('content')
@php
    use App\Support\Money;
    $short = collect($ahead['left'])->search(fn ($left) => $left < 0);
    $cell = fn (float $amount) => $amount == 0 ? '' : number_format($amount);
@endphp
<x-page-head title="Money ahead" subtitle="What should come in and go out, and whether what is at hand covers it"><x-slot:actions><a href="{{ route('reports.cash_ahead', array_filter(['branch' => $branch, 'export' => 'csv'])) }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> By loan</a></x-slot:actions></x-page-head>
<section class="card p-4 mb-4"><div class="flex flex-wrap items-end gap-4">
    <form method="GET" class="w-full sm:w-60"><label class="form-label" for="branch">Branch</label><x-form.select id="branch" name="branch"><option value="">All branches</option>@foreach($branches as $item)<option value="{{ $item->id }}" @selected($branch === $item->id)>{{ $item->name }}</option>@endforeach</x-form.select></form>
    <form method="POST" action="{{ route('reports.cash_ahead.stays') }}" class="flex items-end gap-2">@csrf<div class="w-56"><label class="form-label" for="stays">Savings that usually stay (%)</label><x-form.input type="number" id="stays" name="stays" min="0" max="100" step="any" value="{{ $stays }}" /></div><button class="kade-btn kade-btn-primary">Save</button></form>
</div></section>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-vault" label="At hand now" :value="Money::short($ahead['start'])" hint2="Cash, bank and mobile" />
    <x-stat-card icon="ph-arrow-down-left" label="Comes in within a month" :value="Money::short($ahead['totalIn']['m1'])" hint2="Money we expect" />
    <x-stat-card icon="ph-arrow-up-right" label="Goes out within a month" :value="Money::short($ahead['totalOut']['m1'])" hint2="Money we must pay" />
    <x-stat-card icon="ph-warning" label="Late, not counted" :value="Money::short($ahead['late'])" hint2="It may not come" />
</div>
@if($short !== false)<div class="notice notice-danger mb-4"><i class="ph ph-warning"></i> <span>Money runs short {{ strtolower($names[$short]) === 'within 1 month' ? 'within 1 month' : 'in the time '.strtolower($names[$short]) }}: TZS {{ number_format(abs($ahead['left'][$short])) }} would be missing.</span></div>@endif
<section class="card mb-4"><div class="overflow-x-auto [&_td]:whitespace-nowrap [&_th]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>TZS</th>@foreach($names as $name)<th class="text-right">{{ $name }}</th>@endforeach</tr></thead>
    <tbody>
        @foreach(['in' => ['Comes in', 'totalIn'], 'out' => ['Goes out', 'totalOut']] as $side => [$title, $total])
            <tr><td colspan="7" class="font-semibold bg-[#F4F5FB]">{{ $title }}</td></tr>
            @foreach($ahead[$side] as $label => $row)<tr><td>{{ $label }}</td>@foreach($row as $amount)<td class="text-right tabular-nums">{{ $cell($amount) }}</td>@endforeach</tr>@endforeach
            <tr class="font-semibold"><td>Total</td>@foreach($ahead[$total] as $amount)<td class="text-right tabular-nums">{{ number_format($amount) }}</td>@endforeach</tr>
        @endforeach
        <tr class="font-semibold border-t-2 border-[#D0D5E3]"><td>In less out</td>@foreach($ahead['gap'] as $amount)<td class="text-right tabular-nums {{ $amount < 0 ? 'text-[#B42318]' : '' }}">{{ number_format($amount) }}</td>@endforeach</tr>
        <tr class="font-semibold"><td>Left at the end</td>@foreach($ahead['left'] as $amount)<td class="text-right tabular-nums {{ $amount < 0 ? 'text-[#B42318]' : '' }}">{{ number_format($amount) }}</td>@endforeach</tr>
    </tbody></table></div></section>
<section class="card"><div class="card-header"><h2 class="font-semibold">Loans in the last 12 months</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Month</th><th class="text-right">Paid out</th><th class="text-right">Should have come</th><th class="text-right">Came</th><th class="text-right">Principal</th><th class="text-right">Interest</th><th class="text-right">Fees and penalties</th></tr></thead>
    <tbody>@foreach(array_reverse($past) as $row)<tr><td class="font-medium">{{ $row['month']->format('M Y') }}</td><td class="text-right tabular-nums">{{ $cell($row['paidOut']) }}</td><td class="text-right tabular-nums">{{ $cell($row['due']) }}</td><td class="text-right tabular-nums font-semibold">{{ $cell($row['received']) }}</td><td class="text-right tabular-nums">{{ $cell($row['principal']) }}</td><td class="text-right tabular-nums">{{ $cell($row['interest']) }}</td><td class="text-right tabular-nums">{{ $cell($row['other']) }}</td></tr>@endforeach</tbody></table></div></section>
@endsection
