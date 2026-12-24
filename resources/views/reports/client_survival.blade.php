@extends('layouts.app')

@section('title', 'Client Survival - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-users-three"></i>
        </div>
        <div>
            <h1>Client Survival</h1>
            <p class="subtitle">Client acquisition, retention and dropout over the last 12 months</p>
        </div>
    </div>
    <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-user-plus" label="New Clients (12 mo)" value="{{ number_format(collect($months)->sum('new_clients')) }}" />
    <x-stat-card icon="ph-user-check" label="With Active Loans" value="{{ number_format(collect($months)->sum('active')) }}" />
    <x-stat-card icon="ph-users" label="Retained" value="{{ number_format(collect($months)->sum('retained')) }}" />
    <x-stat-card icon="ph-user-minus" label="Avg Dropout Rate" value="{{ number_format(collect($months)->avg('dropout_rate'), 1) }}%" />
</div>

<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">New vs Active Clients</h3>
    </div>
    <div class="card-body">
        <div class="relative h-72"><canvas id="survivalChart"></canvas></div>
    </div>
</div>

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th class="text-right">New Clients</th>
                    <th class="text-right">Active Clients</th>
                    <th class="text-right">Retained</th>
                    <th class="text-right">Dropout Rate</th>
                </tr>
            </thead>
            <tbody>
                @foreach($months as $month)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $month['label'] }}</td>
                    <td class="text-right text-gray-600">{{ $month['new_clients'] }}</td>
                    <td class="text-right text-gray-900">{{ $month['active'] }}</td>
                    <td class="text-right text-gray-900">{{ $month['retained'] }}</td>
                    <td class="text-right">
                        <span class="badge badge-{{ $month['dropout_rate'] > 40 ? 'red' : ($month['dropout_rate'] > 20 ? 'amber' : 'green') }}">{{ number_format($month['dropout_rate'], 1) }}%</span>
                    </td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const months = @json(array_values($months));

    new Chart(document.getElementById('survivalChart'), {
        type: 'line',
        data: {
            labels: months.map(m => m.label),
            datasets: [
                {
                    label: 'New Clients',
                    data: months.map(m => m.new_clients),
                    borderColor: '#22c55e',
                    backgroundColor: 'rgba(34,197,94,0.15)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 4,
                },
                {
                    label: 'Active Clients',
                    data: months.map(m => m.active),
                    borderColor: '#6E72A8',
                    backgroundColor: 'rgba(110,114,168,0.1)',
                    fill: true,
                    tension: 0.35,
                    pointRadius: 4,
                },
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14 } } }
        }
    });
</script>
@endpush
@endsection