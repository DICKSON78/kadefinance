@extends('layouts.app')

@section('title', 'Dashboard - KADEFinance')

@section('content')
@php
function kadeMoney($amount) {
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

<!-- Page Header -->
<x-page-head icon="fa-th-large" title="Admin Dashboard" subtitle="KADEFinance overview — Clients, Loans and Savings">
    <x-slot:actions>
        <div class="hidden sm:flex items-center gap-2 text-sm text-gray-500">
            <i class="fas fa-calendar text-xs" style="color:#e8b44c;"></i>
            {{ \Carbon\Carbon::now()->format('l, d M Y') }}
        </div>
    </x-slot:actions>
</x-page-head>

<!-- Stat Cards -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4 mb-6">
    <x-stat-card icon="fa-users" tone="brand" label="Total Clients" value="{{ number_format($totalClients) }}" hint2="Registered clients" />
    <x-stat-card icon="fa-money-bill-wave" tone="gold" label="Active Loans" value="{{ number_format($totalActiveLoans) }}" hint2="Loan book – TZS {{ number_format($loanDisbursedThisMonth, 0) }} this month" />
    <x-stat-card icon="fa-chart-line" tone="green" label="Portfolio" value="{{ kadeMoney($portfolioOutstanding) }}" hint2="Outstanding loan balances" />
    <x-stat-card icon="fa-piggy-bank" tone="blue" label="Savings" value="{{ kadeMoney($totalSavings) }}" hint2="{{ number_format($activeSavingsAccounts) }} active accounts" />
    <x-stat-card icon="fa-hand-holding-usd" tone="gold" label="Monthly Collections" value="{{ kadeMoney($collectionsThisMonth) }}" hint2="Total collections this month" />
</div>

<!-- Charts -->
<div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <div class="section-icon"><i class="fas fa-money-bill-trend-up"></i></div>
                Monthly Collections
            </h3>
            <span class="text-xs text-gray-400">Last 6 months</span>
        </div>
        <div class="card-body" style="height: 280px;">
            <canvas id="collectionsChart"></canvas>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <div class="section-icon" style="background: rgba(232,180,76,0.16); color:#9c6117;"><i class="fas fa-money-bill-wave"></i></div>
                Loan Disbursements
            </h3>
            <span class="text-xs text-gray-400">Last 6 months</span>
        </div>
        <div class="card-body" style="height: 280px;">
            <canvas id="disbursementsChart"></canvas>
        </div>
    </div>
</div>

<!-- Quick Actions -->
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="card lg:col-span-1">
        <div class="card-header">
            <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <div class="section-icon" style="background: rgba(232,180,76,0.16); color:#9c6117;"><i class="fas fa-bolt"></i></div>
                Quick Actions
            </h3>
        </div>
        <div class="card-body grid grid-cols-2 gap-3">
            <a href="{{ route('clients.create') }}" class="quick-action">
                <div class="section-icon" style="background:#eff6ff; color:#2563eb;"><i class="fas fa-user-plus"></i></div>
                <p>Register Client</p>
                <small>New client</small>
            </a>
            <a href="{{ route('loans.create') }}" class="quick-action">
                <div class="section-icon" style="background:#f0fdf4; color:#16a34a;"><i class="fas fa-money-bill-wave"></i></div>
                <p>Apply for Loan</p>
                <small>New loan</small>
            </a>
            <a href="{{ route('savings.create') }}" class="quick-action">
                <div class="section-icon" style="background:#fff7ed; color:#d97706;"><i class="fas fa-piggy-bank"></i></div>
                <p>Open Account</p>
                <small>Savings account</small>
            </a>
            <a href="{{ route('loans.applications') }}" class="quick-action">
                <div class="section-icon" style="background:#fdf2f4; color:#800020;"><i class="fas fa-file-signature"></i></div>
                <p>Loan Applications</p>
                <small>Pending</small>
            </a>
        </div>
    </div>

    <!-- Recent Loans -->
    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                <div class="section-icon"><i class="fas fa-clock"></i></div>
                Recent Loans
            </h3>
            <a href="{{ route('loans.index') }}" class="text-xs font-semibold hover:underline" style="color:#800020;">View all →</a>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Client</th>
                        <th class="text-right">Amount</th>
                        <th>Product</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($recentLoans as $loan)
                    <tr>
                        <td class="font-semibold" style="color:#800020;">{{ $loan->loan_no }}</td>
                        <td>{{ $loan->client?->full_name ?? $loan->client_id }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($loan->applied_amount) }}</td>
                        <td>{{ $loan->product?->name }}</td>
                        <td>
                            @php
                                $map = ['Pending'=>'amber','Approved_Level1'=>'blue','Approved'=>'blue','Disbursed'=>'brand','Active'=>'green','Rejected'=>'red','Paid'=>'green','Bad'=>'red','Written_Off'=>'gray'];
                                $cls = $map[$loan->status] ?? 'gray';
                            @endphp
                            <span class="badge badge-{{ $cls }}">{{ str_replace('_',' ',$loan->status) }}</span>
                        </td>
                        <td class="text-gray-500">{{ $loan->created_at?->format('d M Y') }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="text-center py-8 text-gray-400">No loans yet</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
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

    const collectionsData = @json(array_values($monthlyCollections->all()));
    const collectionsLabels = @json(array_keys($monthlyCollections->all()));

    new Chart(document.getElementById('collectionsChart'), {
        type: 'line',
        data: {
            labels: collectionsLabels,
            datasets: [{
                label: 'Collections (TZS)',
                data: collectionsData,
                borderColor: chartColors.primary,
                backgroundColor: chartColors.primarySoft,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: chartColors.primary,
                pointRadius: 4,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    grid: { color: '#f3f4f6' },
                    ticks: {
                        callback: v => v >= 1000000 ? (v/1000000) + 'M' : v >= 1000 ? (v/1000) + 'K' : v
                    }
                },
                x: { grid: { display: false } }
            }
        }
    });

    const disbursementsData = @json(array_values($monthlyDisbursements->all()));
    const disbursementsLabels = @json(array_keys($monthlyDisbursements->all()));

    new Chart(document.getElementById('disbursementsChart'), {
        type: 'bar',
        data: {
            labels: disbursementsLabels,
            datasets: [{
                label: 'Disbursements (TZS)',
                data: disbursementsData,
                backgroundColor: chartColors.goldSoft,
                borderColor: chartColors.gold,
                borderWidth: 2,
                borderRadius: 6,
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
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
