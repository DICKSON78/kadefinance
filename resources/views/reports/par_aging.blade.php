@extends('layouts.app')

@section('title', 'PAR Aging - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-chart-pie"></i>
        </div>
        <div>
            <h1>PAR Aging</h1>
            <p class="subtitle">Portfolio at Risk by age of overdue — {{ now()->format('d M Y') }}</p>
        </div>
    </div>
    <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="fas fa-print"></i> Print</button>
</div>

<!-- Cards -->
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-briefcase" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Total Portfolio<br><span class="text-xs text-gray-400">Outstanding principal</span></p>
            <p class="stat-value">TZS {{ number_format($totalOutstanding) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(220,38,38,0.1);"><i class="fas fa-exclamation-triangle" style="color:#dc2626;"></i></div>
        <div>
            <p class="stat-label">PAR Outstanding</p>
            <p class="stat-value" style="color:#dc2626;">TZS {{ number_format($parOutstanding) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-percent" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">PAR Ratio</p>
            <p class="stat-value {{ $parRatio > 10 ? 'text-red-600' : ($parRatio > 5 ? 'text-yellow-600' : 'text-green-600') }}">{{ number_format($parRatio, 2) }}%</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(59,130,246,0.1);"><i class="fas fa-file-invoice" style="color:#3b82f6;"></i></div>
        <div>
            <p class="stat-label">Active Loans</p>
            <p class="stat-value">{{ number_format($activeLoans->count()) }}</p>
        </div>
    </div>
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
                    <tr class="{{ $bucket['label'] !== 'Current' ? 'bg-red-50/40' : '' }}">
                        <td class="font-semibold {{ $bucket['label'] === 'Current' ? 'text-gray-900' : 'text-red-700' }}">
                            {{ $bucket['label'] }}
                        </td>
                        <td class="text-right text-gray-600">{{ number_format($bucket['count']) }}</td>
                        <td class="text-right font-semibold text-gray-900">TZS {{ number_format($bucket['amount']) }}</td>
                        <td class="text-right">
                            <span class="font-medium {{ $bucket['label'] === 'Current' ? 'text-green-600' : 'text-red-600' }}">{{ number_format($bucket['pct'], 2) }}%</span>
                        </td>
                    </tr>
                    @endforeach
                    <tr class="font-bold" style="background:#f8fafc;">
                        <td class="text-gray-900">Total</td>
                        <td class="text-right text-gray-900">{{ number_format($buckets->sum('count')) }}</td>
                        <td class="text-right" style="color:#800020;">TZS {{ number_format($buckets->sum('amount')) }}</td>
                        <td class="text-right text-gray-900">100.00%</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Chart -->
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">PAR Distribution</h3>
        </div>
        <div class="card-body">
            <canvas id="parDoughnut" height="250"></canvas>
        </div>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const labels = @json($buckets->pluck('label'));
    const amounts = @json($buckets->pluck('amount')->map(fn ($v) => (float) $v));
    const colors = ['#22c55e', '#facc15', '#f97316', '#ef4444', '#dc2626', '#7f1d1d'];

    new Chart(document.getElementById('parDoughnut'), {
        type: 'doughnut',
        data: {
            labels: labels,
            datasets: [{
                data: amounts,
                backgroundColor: colors,
                borderWidth: 2,
                borderColor: '#fff',
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14 } },
                tooltip: {
                    callbacks: {
                        label: ctx => ` ${ctx.label}: TZS ${Number(ctx.raw).toLocaleString()}`
                    }
                }
            }
        }
    });
</script>
@endpush
@endsection