@extends('layouts.app')

@section('title', 'Savings Dashboard - KADEFinance')

@section('content')
@php
function kadeSavingsMoney($amount) {
    if ($amount >= 1000000000) {
        return 'TZS ' . number_format($amount / 1000000000, 2) . 'B';
    } elseif ($amount >= 1000000) {
        return 'TZS ' . number_format($amount / 1000000, 2) . 'M';
    } elseif ($amount >= 1000) {
        return 'TZS ' . number_format($amount / 1000, 1) . 'K';
    }
    return 'TZS ' . number_format($amount, 0);
}
@endphp

<x-page-head icon="fa-chart-pie" title="Savings Dashboard" subtitle="Overview of savings accounts, deposits and interest">
    <x-slot:actions>
        <a href="{{ route('savings.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i>
            <span>Open Account</span>
        </a>
        <a href="{{ route('savings.post_interest') }}" class="kade-btn kade-btn-gold">
            <i class="fas fa-calculator"></i>
            <span>Post Interest</span>
        </a>
        <a href="{{ route('savings.interest_history') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-history"></i>
            <span>Interest History</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Stat Cards -->
<div class="grid grid-cols-1 xs:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4 mb-6">
    <x-stat-card icon="fa-piggy-bank" tone="brand" label="Total Accounts" value="{{ number_format($stats['total_accounts']) }}" hint2="Active savings accounts" />
    <x-stat-card icon="fa-wallet" tone="green" label="Total Balance" value="{{ kadeSavingsMoney($stats['total_balance']) }}" hint2="Aggregate savings" />
    <x-stat-card icon="fa-chart-line" tone="blue" label="Avg Balance" value="{{ kadeSavingsMoney($stats['avg_balance']) }}" hint2="Per account average" />
    <x-stat-card icon="fa-arrow-down" tone="gold" label="Total Deposits" value="{{ kadeSavingsMoney($stats['total_deposits']) }}" hint2="Lifetime deposits" />
    <x-stat-card icon="fa-arrow-up" tone="red" label="Total Withdrawals" value="{{ kadeSavingsMoney($stats['total_withdrawals']) }}" hint2="Lifetime withdrawals" />
</div>

<!-- Chart + Recent Transactions -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="card">
        <div class="card-header">
            <div>
                <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                    <div class="section-icon"><i class="fas fa-chart-bar"></i></div>
                    Monthly Trends
                </h3>
                <p class="text-xs text-gray-500 mt-0.5">Last 6 months</p>
            </div>
        </div>
        <div class="card-body">
            <canvas id="savingsChart" height="120"></canvas>
        </div>
    </div>

    <x-data-card title="Recent Transactions" :count="$recent->count()">
        <x-slot:actions>
            <a href="{{ route('savings.index') }}" class="text-xs font-semibold hover:underline" style="color:#800020;">View All →</a>
        </x-slot:actions>

        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Client</th>
                    <th>Type</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recent as $t)
                <tr>
                    <td class="text-gray-500">{{ $t->created_at?->format('d/m/Y') }}</td>
                    <td>
                        <a href="{{ route('savings.show', $t->account?->id) }}" class="font-semibold hover:underline" style="color:#800020;">
                            {{ $t->account?->account_no ?? '—' }}
                        </a>
                    </td>
                    <td>
                        <div class="cell-client">
                            <x-avatar :name="$t->account?->client?->full_name ?? ''" tone="gold" />
                            <div><strong>{{ $t->account?->client?->full_name ?? '—' }}</strong></div>
                        </div>
                    </td>
                    <td>
                        @php
                            $badge = ['Deposit' => 'green', 'Withdrawal' => 'red', 'Interest' => 'blue', 'Transfer_In' => 'amber', 'Transfer_Out' => 'amber'];
                        @endphp
                        <span class="badge badge-{{ $badge[$t->type] ?? 'gray' }}">{{ $t->type }}</span>
                    </td>
                    <td class="text-right tabular-nums font-semibold {{ $t->type === 'Deposit' || $t->type === 'Transfer_In' ? 'text-emerald-600' : 'text-red-600' }}">TZS {{ number_format($t->amount) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5">
                        <x-empty icon="fa-receipt" title="No recent transactions" subtitle="Transactions will appear here as they are recorded." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </x-data-card>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    const chartColors = {
        primary: '#800020',
        primarySoft: 'rgba(128,0,32,0.12)',
        gold: '#e8b44c',
        goldSoft: 'rgba(232,180,76,0.2)',
    };

    const trends = @json($trends);
    const months = trends.map(t => t.month);
    const deposits = trends.map(t => parseFloat(t.deposits || 0));
    const withdrawals = trends.map(t => parseFloat(t.withdrawals || 0));

    new Chart(document.getElementById('savingsChart'), {
        type: 'bar',
        data: {
            labels: months,
            datasets: [
                {
                    label: 'Deposits',
                    data: deposits,
                    backgroundColor: 'rgba(128,0,32,0.7)',
                    borderColor: chartColors.primary,
                    borderWidth: 1,
                    borderRadius: 5,
                },
                {
                    label: 'Withdrawals',
                    data: withdrawals,
                    backgroundColor: chartColors.goldSoft,
                    borderColor: chartColors.gold,
                    borderWidth: 1,
                    borderRadius: 5,
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { position: 'bottom' },
                tooltip: {
                    callbacks: {
                        label: ctx => ctx.dataset.label + ': TZS ' + ctx.parsed.y.toLocaleString()
                    }
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: { color: '#f3f4f6' },
                    ticks: {
                        callback: v => v >= 1000000 ? (v/1000000) + 'M' : v >= 1000 ? (v/1000) + 'K' : v
                    }
                },
                x: { grid: { display: false } }
            }
        }
    });
</script>
@endpush