@extends('layouts.app')

@section('title', 'Loan Class Changes - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $tabs = ['moves' => ['Money that moved', 'ph-arrows-left-right'], 'list' => ['Each change', 'ph-list-bullets']];
    $open = request()->hasAny(['page', 'search', 'sort', 'way']) ? 'list' : 'moves';
    $figure = fn (float $value) => $value > 0 ? number_format($value) : '—';
    $bad = $moves['nonPerformingFrom'];
    $badShare = $moves['end'] > 0 ? round($moves['badEnd'] / $moves['end'] * 100, 1) : 0;
@endphp

<x-page-head title="Loan Class Changes" subtitle="Loans that got worse or better, {{ $period->label() }}">
    <x-slot:actions>
        <a href="{{ route('reports.loan_classes', $period->query() + array_filter(['way' => $way]) + ['view' => 'csv']) }}" class="kade-btn kade-btn-outline no-print"><i class="ph ph-file-csv"></i> CSV</a>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
    </x-slot:actions>
</x-page-head>

<x-period-filter :period="$period" route="reports.loan_classes" :keep="['way']" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-briefcase" label="Owed at the start" :value="Money::short($moves['start'])" :hint2="Money::short($moves['end']).' at the end'" />
    <x-stat-card icon="ph-trend-down" label="Got worse" :value="Money::short($moves['worse']['amount'])" :hint2="number_format($moves['worse']['loans']).' '.Str::plural('loan', $moves['worse']['loans'])" />
    <x-stat-card icon="ph-trend-up" label="Got better" :value="Money::short($moves['better']['amount'])" :hint2="number_format($moves['better']['loans']).' '.Str::plural('loan', $moves['better']['loans'])" />
    <x-stat-card icon="ph-warning" label="Non-performing" :value="Money::short($moves['badEnd'])" :hint2="$badShare.'% of the portfolio, was '.Money::short($moves['badStart'])" />
</div>

<div x-data="{
        tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : '{{ $open }}',
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
    }">
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-print" role="tablist" aria-label="Loan class changes">
        @foreach($tabs as $key => [$label, $icon])
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm" :class="tab === '{{ $key }}' && 'active'" :aria-selected="tab === '{{ $key }}'" @click="show('{{ $key }}')"><i class="ph {{ $icon }}"></i> {{ $label }}</button>
        @endforeach
    </div>

    <section role="tabpanel" id="panel-moves" aria-labelledby="tab-moves" class="card" x-show="tab === 'moves'">
        <div class="card-header"><h2 class="font-semibold">Where the principal of each class went</h2></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table data-plain class="kade-table">
                <thead><tr><th>Class at the start</th><th class="text-right">Owed</th>@foreach($moves['classes'] as $class)<th class="text-right">{{ $class }}</th>@endforeach<th class="text-right">Paid</th><th class="text-right">Written off</th></tr></thead>
                <tbody>
                    @foreach($moves['rows'] as $was => $row)
                        <tr>
                            <td class="font-medium">{{ $row['class'] }}<span class="block text-xs font-normal text-gray-600">{{ number_format($row['loans']) }} {{ Str::plural('loan', $row['loans']) }}</span></td>
                            <td class="text-right tabular-nums font-semibold">{{ $figure($row['start']) }}</td>
                            @foreach($row['to'] as $is => $amount)
                                <td class="text-right tabular-nums {{ $amount <= 0 ? '' : ($is > $was ? 'bg-[#FDEFEA]' : ($is < $was ? 'bg-[#E6F2EC]' : 'bg-[#EDF0F9]')) }}">{{ $figure($amount) }}@if($amount > 0)<span class="block text-xs text-gray-600">{{ round($amount / $row['start'] * 100, 1) }}%</span>@endif</td>
                            @endforeach
                            <td class="text-right tabular-nums">{{ $figure($row['paid']) }}</td>
                            <td class="text-right tabular-nums">{{ $figure($row['off']) }}</td>
                        </tr>
                    @endforeach
                    <tr><td class="font-medium">Lent in the period</td><td></td>@foreach($moves['new'] as $amount)<td class="text-right tabular-nums">{{ $figure($amount) }}</td>@endforeach<td></td><td></td></tr>
                </tbody>
                <tfoot><tr class="bg-[#EDF0F9] font-semibold text-sm"><td class="px-4 py-3">Owed at the end</td><td class="px-4 py-3 text-right tabular-nums">{{ $figure($moves['end']) }}</td>@foreach($moves['new'] as $is => $amount)<td class="px-4 py-3 text-right tabular-nums">{{ $figure(array_sum(array_column(array_column($moves['rows'], 'to'), $is)) + $amount) }}</td>@endforeach<td colspan="2"></td></tr></tfoot>
            </table>
        </div>
        <p class="px-5 py-4 text-sm text-gray-600">Both days are classed by the ranges in use now{{ $perClient ? ', and all loans of a client take the class of the worst one' : '' }}. {{ $moves['classes'][$bad] }} and worse count as non-performing.</p>
    </section>

    <section role="tabpanel" id="panel-list" aria-labelledby="tab-list" class="card" x-show="tab === 'list'" x-cloak>
        <div class="card-header"><h2 class="font-semibold">Each change, as it was written down</h2>
            <div class="flex gap-2 no-print">@foreach(['' => 'All', 'worse' => 'Worse', 'better' => 'Better'] as $value => $label)<a href="{{ route('reports.loan_classes', $period->query() + array_filter(['way' => $value])) }}#list" class="kade-chip {{ (string) $way === $value ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
        </div>
        <x-list-tools :rows="$changes" />
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Date</th><th>Loan</th><th>Client</th><th>Change</th><th class="text-right">Days late</th><th class="text-right">Principal owed</th><th>Why</th></tr></thead>
                <tbody>
                    @forelse($changes as $change)
                        <tr>
                            <td>{{ $change->changed_on->format('d M Y') }}</td>
                            <td>@if($change->loan)<a href="{{ route('loans.show', $change->loan) }}" class="font-medium text-[#4E5186] hover:underline">{{ $change->loan->loan_no }}</a>@endif</td>
                            <td><x-person :of="$change->loan?->client" /></td>
                            <td>@include('loans._class_change')</td>
                            <td class="text-right tabular-nums">{{ number_format($change->days_late) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($change->principal) }}</td>
                            <td>{{ $change->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7"><x-empty icon="ph-arrows-left-right" title="No change in these days" subtitle="Changes are written down each night, and when the terms of a loan change." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($changes->hasPages())<div class="px-5 py-4">{{ $changes->links() }}</div>@endif
    </section>
</div>
@endsection
