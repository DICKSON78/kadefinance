@extends('layouts.app')

@section('title', 'Portfolio Trend - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-chart-line-up"></i>
        </div>
        <div>
            <h1>Portfolio Trend</h1>
            <p class="subtitle">The portfolio and its risk at the end of each month</p>
        </div>
    </div>
    <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-file-text" label="New Loans (12 mo)" value="{{ number_format(collect($months)->sum('new_loans')) }}" hint2="Loans paid out" />
    <x-stat-card icon="ph-money-wavy" label="Disbursed (12 mo)" value="TZS {{ number_format(collect($months)->sum('disbursed')) }}" hint2="Given to borrowers" />
    <x-stat-card icon="ph-money-wavy" label="Collected (12 mo)" value="TZS {{ number_format(collect($months)->sum('collections')) }}" hint2="Paid by borrowers" />
    <x-stat-card icon="ph-warning-circle" label="PAR over 30 days" value="{{ $months->last()['par30'] }}%" hint2="{{ $months->first()['par30'] }}% twelve months ago" />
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
                    <th class="text-right">Loans running</th>
                    <th class="text-right">Portfolio</th>
                    <th class="text-right">PAR 1+</th>
                    <th class="text-right">PAR 30+</th>
                </tr>
            </thead>
            <tbody>
                @foreach($months as $month)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $month['label'] }}</td>
                    <td class="text-right text-gray-600">{{ $month['new_loans'] }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($month['disbursed']) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($month['collections']) }}</td>
                    <td class="text-right text-gray-600">{{ number_format($month['loans']) }}</td>
                    <td class="text-right font-semibold" style="color:#4E5186;">TZS {{ number_format($month['portfolio']) }}</td>
                    <td class="text-right">{{ $month['par1'] }}%</td>
                    <td class="text-right {{ $month['par30'] > 5 ? 'text-red-600 font-semibold' : '' }}">{{ $month['par30'] }}%</td>
                </tr>
                @endforeach
                <tr class="font-bold" style="background:#f8fafc;">
                    <td class="text-gray-900">Total</td>
                    <td class="text-right">{{ number_format(collect($months)->sum('new_loans')) }}</td>
                    <td class="text-right" style="color:#4E5186;">TZS {{ number_format(collect($months)->sum('disbursed')) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format(collect($months)->sum('collections')) }}</td>
                    <td colspan="4"></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
<script>
    const months = @json($months->values());

    new Chart(document.getElementById('trendChart'), {
        type: 'bar',
        data: {
            labels: months.map(m => m.label),
            datasets: [
                { label: 'Disbursed', data: months.map(m => m.disbursed), backgroundColor: '#6E72A8' },
                { label: 'Collected', data: months.map(m => m.collections), backgroundColor: '#F69872' },
                { label: 'Portfolio', data: months.map(m => m.portfolio), type: 'line', borderColor: '#8FC1E3', backgroundColor: '#8FC1E3', tension: .3 },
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