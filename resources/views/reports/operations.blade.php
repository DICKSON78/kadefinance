@extends('layouts.app')

@section('title', 'Operations Dashboard')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Operations Dashboard</h1>
        <div class="flex items-center gap-3">
            <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
            <div class="text-sm text-gray-500">
                Updated: {{ now()->format('d/m/Y H:i') }}
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card icon="ph-users-three" label="Total Clients" value="{{ number_format($clients) }}" hint2="{{ number_format($activeClients) }} active" />

        <x-stat-card icon="ph-file-text" label="Total Loans" value="{{ number_format($totalLoans) }}" hint2="{{ number_format($activeLoans) }} active" />

        <x-stat-card icon="ph-piggy-bank" label="Savings Accounts" value="{{ number_format($savingsAccounts) }}" hint2="Total: {{ number_format($totalSavings, 0) }}" />

        <x-stat-card icon="ph-warning" label="Overdue Loans" value="{{ number_format($overdueLoans) }}" hint2="With a payment past due" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="card">
            <div class="card-header">
                <h2 class="text-lg font-semibold text-gray-900">Loan Status</h2>
            </div>
            <div class="card-body space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-sm text-gray-600">Pending</span>
                    <span class="badge bg-yellow-100 text-yellow-800">{{ number_format($pendingLoans) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-gray-600">Disbursed</span>
                    <span class="badge bg-blue-100 text-blue-800">{{ number_format($disbursedLoans) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-gray-600">Active</span>
                    <span class="badge bg-green-100 text-green-800">{{ number_format($activeLoans) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-gray-600">Paid</span>
                    <span class="badge bg-gray-100 text-gray-800">{{ number_format($paidLoans) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-sm text-gray-600">Overdue</span>
                    <span class="badge bg-red-100 text-red-800">{{ number_format($overdueLoans) }}</span>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="text-lg font-semibold text-gray-900">This Month's Activity</h2>
            </div>
            <div class="card-body space-y-4">
                <div>
                    <p class="text-sm text-gray-500">Loans Disbursed</p>
                    <p class="text-xl font-bold text-gray-900">{{ number_format($thisMonthDisbursed, 0) }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Collections Received</p>
                    <p class="text-xl font-bold text-green-600">{{ number_format($thisMonthCollected, 0) }}</p>
                </div>
                @php
                    $collectionRate = $thisMonthDue > 0 ? $thisMonthPaid / $thisMonthDue * 100 : null;
                @endphp
                <div>
                    <p class="text-sm text-gray-500">Collected of what fell due</p>
                    <div class="flex items-center gap-2">
                        <div class="flex-1 bg-gray-200 rounded-full h-2">
                            <div class="bg-green-500 h-2 rounded-full" style="width: {{ min($collectionRate ?? 0, 100) }}%"></div>
                        </div>
                        <span class="text-sm font-medium {{ $collectionRate === null ? 'text-gray-500' : ($collectionRate > 80 ? 'text-green-600' : 'text-red-600') }}">
                            {{ $collectionRate === null ? 'Nothing due yet' : number_format($collectionRate, 1).'%' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="text-lg font-semibold text-gray-900">Quick Actions</h2>
            </div>
            <div class="card-body space-y-3">
                @can('loans.apply')
                <a href="{{ route('loans.create') }}" class="kade-btn w-full justify-center kade-btn-primary">
                    Start New Loan
                </a>
                @endcan
                @can('clients.manage')
                <a href="{{ route('clients.create') }}" class="kade-btn w-full justify-center kade-btn-gold">
                    Add New Client
                </a>
                @endcan
                <a href="{{ route('reports.portfolio') }}" class="kade-btn w-full justify-center kade-btn-outline">
                    Loan Report
                </a>
                <a href="{{ route('reports.collections') }}" class="kade-btn w-full justify-center kade-btn-outline">
                    Collections Report
                </a>
                <a href="{{ route('reports.par') }}" class="kade-btn w-full justify-center kade-btn-outline">
                    Risk Report
                </a>
            </div>
        </div>
    </div>
</div>
@endsection