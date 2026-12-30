@extends('layouts.app')

@section('title', 'Loan Risk Report')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Portfolio at Risk (PAR)</h1>
        <form method="GET" class="flex items-end gap-2 no-print"><div><label class="form-label" for="as_of">As at</label><x-form.input type="date" id="as_of" name="as_of" value="{{ $asOf->toDateString() }}" max="{{ today()->toDateString() }}" /></div>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button></form>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card icon="ph-briefcase" label="Portfolio" hint2="Principal still owed" value="{{ number_format($totalOutstanding, 0) }}" />
        <x-stat-card icon="ph-warning" label="On late loans" hint2="Whole principal of loans in arrears" value="{{ number_format($overdueAmount, 0) }}" />
        <x-stat-card icon="ph-percent" label="Risk Ratio (PAR)" value="{{ number_format($parRatio, 1) }}%" hint2="Late principal in the portfolio" />
    <x-stat-card icon="ph-files" label="Late loans" hint2="At least one day late" value="{{ number_format($atRiskCount) }}" />
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Risk Distribution</h2>
        </div>
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Bucket</th>
                        <th class="text-right">Loan Count</th>
                        <th class="text-right">Amount</th>
                        <th class="text-right">Percentage</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($buckets as $bucket)
                        <tr>
                            <td class="font-medium">{{ $bucket['label'] }}</td>
                            <td class="text-right">{{ number_format($bucket['count']) }}</td>
                            <td class="text-right">{{ number_format($bucket['amount'], 0) }}</td>
                            <td class="text-right">
                                @php
                                    $pctColor = $bucket['label'] === 'Current' ? 'text-gray-900' : ($bucket['pct'] > 5 ? 'text-red-600' : ($bucket['pct'] > 2 ? 'text-yellow-600' : 'text-green-600'));
                                @endphp
                                <span class="{{ $pctColor }} font-medium">{{ number_format($bucket['pct'], 1) }}%</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-gray-500 py-8">No risk data.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="text-lg font-semibold text-gray-900">Summary</h2>
        </div>
        <div class="card-body">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <p class="text-sm text-gray-500">Total Loans at Risk</p>
                    <p class="text-lg font-semibold text-gray-900">
                        {{ number_format($atRiskCount) }}
                    </p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Total Amount at Risk</p>
                    <p class="text-lg font-semibold text-red-600">
                        {{ number_format($overdueAmount, 0) }}
                    </p>
                </div>
            </div>
            <div class="mt-4 p-3 rounded-lg {{ $parRatio > 5 ? 'bg-red-50 border border-red-200' : ($parRatio > 2 ? 'bg-yellow-50 border border-yellow-200' : 'bg-green-50 border border-green-200') }}">
                <p class="text-sm font-medium {{ $parRatio > 5 ? 'text-red-800' : ($parRatio > 2 ? 'text-yellow-800' : 'text-green-800') }}">
                    @if($parRatio > 5)
                        Alert: Risk ratio is too high. Immediate action required.
                    @elseif($parRatio > 2)
                        Warning: Risk ratio is high. Monitor overdue loans.
                    @else
                        Status is good. Risk ratio is below the acceptable level.
                    @endif
                </p>
            </div>
        </div>
    </div>
</div>
@endsection