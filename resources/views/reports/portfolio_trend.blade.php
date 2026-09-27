@extends('layouts.app')

@section('title', 'Portfolio Trend - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-chart-line"></i>
        </div>
        <div>
            <h1>Portfolio Trend</h1>
            <p class="subtitle">12-month trend of disbursements, collections and portfolio</p>
        </div>
    </div>
    <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="fas fa-print"></i> Print</button>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-file-invoice" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">New Loans (12 mo)</p>
            <p class="stat-value">{{ number_format(collect($months)->sum('new_loans')) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-money-bill-wave" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">Disbursed (12 mo)</p>
            <p class="stat-value">TZS {{ number_format(collect($months)->sum('disbursed')) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(34,197,94,0.12);"><i class="fas fa-hand-holding-usd" style="color:#22c55e;"></i></div>
        <div>
            <p class="stat-label">Collected (12 mo)</p>
            <p class="stat-value">TZS {{ number_format(collect($months)->sum('collections')) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(239,68,68,0.1);"><i class="fas fa-exclamation-circle" style="color:#ef4444;"></i></div>
        <div>
            <p class="stat-label">PAR Amount (12 mo)</p>
            <p class="stat-value" style="color:#dc2626;">TZS {{ number_format(collect($months)->sum('par_amount')) }}</p>
        </div>
    </div>
</div>

<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Monthly Disbursed vs Collected vs Portfolio</h3>
    </div>
    <div class="card-body">
        <canvas id="trendChart" height="110"></canvas>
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
                    <th class="text-right">Active Portfolio</th>
                    <th class="text-right">PAR Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($months as $month)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $month['label'] }}</td>
                    <td class="text-right text-gray-600">{{ $month['new_loans'] }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($month['disbursed']) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($month['collections']) }}</td>
                    <td class="text-right" style="color:#800020;">TZS {{ number_format($month['active_portfolio']) }}</td>
                    <td class="text-right {{ $month['par_amount'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">TZS {{ number_format($month['par_amount']) }}</td>
                </tr>
                @endforeach
                <tr class="font-bold" style="background:#f8fafc;">
                    <td class="text-gray-900">Total</td>
                    <td class="text-right">{{ number_format(collect($months)->sum('new_loans')) }}</td>
                    <td class="text-right" style="color:#800020;">TZS {{ number_format(collect($months)->sum('disbursed')) }}</td>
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
                { label: 'Disbursed', data: months.map(m => m.disbursed), backgroundColor: 'rgba(128,0,32,0.8)' },
                { label: 'Collected', data: months.map(m => m.collections), backgroundColor: 'rgba(232,180,76,0.85)' },
                { label: 'Active Portfolio', data: months.map(m => m.active_portfolio), backgroundColor: 'rgba(59,130,246,0.55)' },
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