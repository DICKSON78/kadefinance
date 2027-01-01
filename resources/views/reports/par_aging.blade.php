@extends('layouts.app')

@section('title', 'PAR Aging - FedhaDesk')

@section('content')
{{-- From good to worst, the same colours in the table and in the ring. --}}
@php $tones = ['#1B7F52', '#FCC077', '#F69872', '#DE6A3F', '#C8432B', '#7A2418']; @endphp
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-chart-pie-slice"></i>
        </div>
        <div>
            <h1>PAR Aging</h1>
            <p class="subtitle">Portfolio at Risk by age of overdue — {{ $asOf->format('d M Y') }}</p>
        </div>
    </div>
    <form method="GET" class="flex items-end gap-2 no-print"><div><label class="form-label" for="as_of">As at</label><x-form.input type="date" id="as_of" name="as_of" value="{{ $asOf->toDateString() }}" max="{{ today()->toDateString() }}" /></div>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button></form>
</div>

<!-- Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-briefcase" label="Total Portfolio" value="TZS {{ number_format($totalOutstanding) }}" hint2="Outstanding principal" />
    <x-stat-card icon="ph-warning" label="PAR Outstanding" value="TZS {{ number_format($parOutstanding) }}" hint2="Principal of late loans" />
    <x-stat-card icon="ph-percent" label="PAR Ratio" value="{{ number_format($parRatio, 2) }}%" hint2="Part of the portfolio" />
    <x-stat-card icon="ph-file-text" label="Active Loans" value="{{ number_format($activeLoans->count()) }}" hint2="Paid out, not finished" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Table -->
    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Aging Distribution</h3>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Aging Bucket</th>
                        <th class="text-right">Loan Count</th>
                        <th class="text-right">Outstanding</th>
                        <th class="text-right">% of Portfolio</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($buckets as $bucket)
                    <tr>
                        <td class="font-semibold">
                            <span class="inline-flex items-center gap-2.5"><i class="w-3 h-3 rounded" style="background:{{ $tones[$loop->index] }}"></i>{{ $bucket['label'] }}</span>
                        </td>
                        <td class="text-right text-gray-600">{{ number_format($bucket['count']) }}</td>
                        <td class="text-right font-semibold text-gray-900">TZS {{ number_format($bucket['amount']) }}</td>
                        <td class="text-right">
                            {{ number_format($bucket['pct'], 2) }}%
                        </td>
                    </tr>
                    @endforeach
                    <tr class="font-bold" style="background:#f8fafc;">
                        <td class="text-gray-900">Total</td>
                        <td class="text-right text-gray-900">{{ number_format($buckets->sum('count')) }}</td>
                        <td class="text-right" style="color:#4E5186;">TZS {{ number_format($buckets->sum('amount')) }}</td>
                        <td class="text-right text-gray-900">100.00%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Chart -->
    <section class="card">
        <div class="card-header"><div><h3 class="text-lg font-semibold text-gray-900">PAR Distribution</h3><p class="text-sm text-gray-600">Outstanding principal in TZS</p></div></div>
        <x-ring-chart title="PAR distribution" :parts="$buckets->values()->map(fn ($bucket, $at) => [$bucket['label'], (float) $bucket['amount'], $tones[$at]])->all()" :middle="number_format($parRatio, 1).'%'" under="late by a day or more">
            @php $deep = (float) $buckets->slice(2)->sum('pct'); @endphp
            <p class="soft-row"><span>PAR 30, late more than 30 days</span><span class="tabular-nums">{{ number_format($deep, 1) }}%</span></p>
        </x-ring-chart>
    </section>
</div>
@endsection
