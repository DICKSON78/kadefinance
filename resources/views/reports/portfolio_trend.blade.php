@extends('layouts.app')

@section('title', 'Portfolio Trend - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-chart-line-up"></i>
        </div>
        <div>
            <h1>Portfolio Trend</h1>
            <p class="subtitle">12-month trend of disbursements, collections and portfolio</p>
        </div>
    </div>
    <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-file-text" label="New Loans (12 mo)" value="{{ number_format(collect($months)->sum('new_loans')) }}" />
    <x-stat-card icon="ph-money-wavy" label="Disbursed (12 mo)" value="TZS {{ number_format(collect($months)->sum('disbursed')) }}" />
    <x-stat-card icon="ph-hand-coins" label="Collected (12 mo)" value="TZS {{ number_format(collect($months)->sum('collections')) }}" />
    <x-stat-card icon="ph-warning-circle" label="Overdue Now" value="TZS {{ number_format(collect($months)->sum('par_amount')) }}" />
</div>

<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Monthly Disbursed and Collected</h3>
    </div>
    <div class="card-body">
        <div class="relative h-72"><canvas id="trendChart"></canvas></div>
    </div>
</div>

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th class="text-right">New Loans</th>
                    <th class="text-right">Disbursed</th>
                    <th class="text-right">Collections</th>
                    <th class="text-right">Still Being Repaid</th>
                    <th class="text-right">Overdue Now</th>
                </tr>
            </thead>
            <tbody>
                @foreach($months as $month)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $month['label'] }}</td>
                    <td class="text-right text-gray-600">{{ $month['new_loans'] }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($month['disbursed']) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($month['collections']) }}</td>
                    <td class="text-right" style="color:#2F5D5B;">TZS {{ number_format($month['active_portfolio']) }}</td>
                    <td class="text-right {{ $month['par_amount'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">TZS {{ number_format($month['par_amount']) }}</td>
                </tr>
                @endforeach
                <tr class="font-bold" style="background:#f8fafc;">
                    <td class="text-gray-900">Total</td>
                    <td class="text-right">{{ number_format(collect($months)->sum('new_loans')) }}</td>
                    <td class="text-right" style="color:#2F5D5B;">TZS {{ number_format(collect($months)->sum('disbursed')) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format(collect($months)->sum('collections')) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format(collect($months)->sum('active_portfolio')) }}</td>
                    <td class="text-right text-red-600">TZS {{ number_format(collect($months)->sum('par_amount')) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const months = @json(array_values($months));

    new Chart(document.getElementById('trendChart'), {
        type: 'bar',
        data: {
            labels: months.map(m => m.label),
            datasets: [
                { label: 'Disbursed', data: months.map(m => m.disbursed), backgroundColor: '#6E72A8' },
                { label: 'Collected', data: months.map(m => m.collections), backgroundColor: '#F69872' },
                { label: 'Still being repaid', data: months.map(m => m.active_portfolio), backgroundColor: '#8FC1E3' },
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: {
                x: { stacked: false },
                y: { beginAtZero: true, ticks: { callback: v => 'TZS ' + Number(v / 1000).toLocaleString() + 'k' } }
            },
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14 } },
                tooltip: { callbacks: { label: ctx => ` ${ctx.dataset.label}: TZS ${Number(ctx.raw).toLocaleString()}` } }
            }
        }
    });
</script>
@endpush
@endsection