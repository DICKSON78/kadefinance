@extends('layouts.app')

@section('title', 'Client Retention - FedhaDesk')

@section('content')
@php
    $finished = $months->sum('finished');
    $left = $months->sum('left');
@endphp
<x-page-head title="Do clients stay?" subtitle="What clients did after they finished a loan, last 12 months">
    <x-slot:actions><button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button></x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-user-plus" label="New clients" :value="number_format($months->sum('new'))" hint2="In the months shown" />
    <x-stat-card icon="ph-checks" label="Finished a loan" :value="number_format($finished)" hint2="Paid it to the end" />
    <x-stat-card icon="ph-user-check" label="Stayed" :value="number_format($finished - $left)" hint2="Took another loan or still save" />
    <x-stat-card icon="ph-user-minus" label="Left" :value="number_format($left)" :hint2="$finished > 0 ? round($left / $finished * 100, 1).'% of those who finished' : 'Nobody has finished a loan yet'" />
</div>

<section class="card p-5 mb-4">
    <h2 class="font-semibold">New clients and borrowers</h2>
    <p class="text-sm text-gray-500">Per month</p>
    <x-chart class="h-64 mt-4" title="New clients and borrowers, per month" :money="false" :labels="$months->pluck('label')" :sets="[['label' => 'New clients', 'values' => $months->pluck('new'), 'color' => '#8FC1E3'], ['label' => 'Received a loan', 'values' => $months->pluck('borrowed'), 'color' => '#F69872']]" />
</section>

<section class="card">
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Month</th><th class="text-right">New clients</th><th class="text-right">Received a loan</th><th class="text-right">Finished a loan</th><th class="text-right">Of those, left</th><th class="text-right">Dropout rate</th></tr></thead>
            <tbody>
                @foreach($months as $month)
                    <tr>
                        <td class="font-medium">{{ $month['label'] }}</td>
                        @foreach(['new', 'borrowed', 'finished', 'left'] as $figure)<td class="text-right tabular-nums">{{ number_format($month[$figure]) }}</td>@endforeach
                        <td class="text-right">@if($month['rate'] !== null)<span class="badge badge-{{ $month['rate'] > 40 ? 'red' : ($month['rate'] > 20 ? 'amber' : 'green') }}">{{ $month['rate'] }}%</span>@else — @endif</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</section>
@endsection
