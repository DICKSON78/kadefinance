@extends('layouts.app')

@section('title', 'Loan Risk Report')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Portfolio at Risk (PAR)</h1>
        <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="fas fa-print"></i> Print</button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="stat-card">
            <p class="text-sm text-gray-500">Total Outstanding</p>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($totalOutstanding, 0) }}</p>
        </div>
        <div class="stat-card">
            <p class="text-sm text-gray-500">Overdue Amount</p>
            <p class="text-2xl font-bold text-red-600">{{ number_format($overdueAmount, 0) }}</p>
        </div>
        <div class="stat-card">
            <p class="text-sm text-gray-500">Risk Ratio (PAR)</p>
            <p class="text-2xl font-bold {{ $parRatio > 5 ? 'text-red-600' : ($parRatio > 2 ? 'text-yellow-600' : 'text-green-600') }}">
                {{ number_format($parRatio, 1) }}%
            </p>
        </div>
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
                                    $pctColor = $bucket['pct'] > 5 ? 'text-red-600' : ($bucket['pct'] > 2 ? 'text-yellow-600' : 'text-green-600');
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
                        {{ number_format(collect($buckets)->sum('count')) }}
                    </p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Total Amount at Risk</p>
                    <p class="text-lg font-semibold text-red-600">
                        {{ number_format(collect($buckets)->sum('amount'), 0) }}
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