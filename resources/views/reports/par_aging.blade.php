@extends('layouts.app')

@section('title', 'PAR Aging - FedhaDesk')

@section('content')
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
                        <td class="text-right" style="color:#4E5186;">TZS {{ number_format($buckets->sum('amount')) }}</td>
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
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js" integrity="sha384-9nhczxUqK87bcKHh20fSQcTGD4qq5GhayNYSYWqwBkINBhOfQLg/P5HG5lF1urn4" crossorigin="anonymous"></script>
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