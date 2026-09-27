@extends('layouts.app')

@section('title', 'Operations Dashboard')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Operations Dashboard</h1>
        <div class="flex items-center gap-3">
            <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="fas fa-print"></i> Print</button>
            <div class="text-sm text-gray-500">
                Updated: {{ now()->format('d/m/Y H:i') }}
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="stat-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-blue-100 flex items-center justify-center">
                    <svg class="w-5 h-5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Total Clients</p>
                    <p class="text-2xl font-bold text-gray-900">{{ number_format($clients) }}</p>
                    <p class="text-xs text-gray-400">{{ number_format($activeClients) }} active</p>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-purple-100 flex items-center justify-center">
                    <svg class="w-5 h-5 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Total Loans</p>
                    <p class="text-2xl font-bold text-gray-900">{{ number_format($totalLoans) }}</p>
                    <p class="text-xs text-gray-400">{{ number_format($activeLoans) }} active</p>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-green-100 flex items-center justify-center">
                    <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Savings Accounts</p>
                    <p class="text-2xl font-bold text-gray-900">{{ number_format($savingsAccounts) }}</p>
                    <p class="text-xs text-gray-400">Total: {{ number_format($totalSavings, 0) }}</p>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-red-100 flex items-center justify-center">
                    <svg class="w-5 h-5 text-red-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-2.5L13.732 4.5c-.77-.833-2.694-.833-3.464 0L3.34 16.5c-.77.833.192 2.5 1.732 2.5z"/>
                    </svg>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Overdue Loans</p>
                    <p class="text-2xl font-bold text-red-600">{{ number_format($overdueLoans) }}</p>
                </div>
            </div>
        </div>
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
                    <p class="text-xl font-bold text-[#800020]">{{ number_format($thisMonthDisbursed, 0) }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Collections Received</p>
                    <p class="text-xl font-bold text-green-600">{{ number_format($thisMonthCollected, 0) }}</p>
                </div>
                @php
                    $collectionRate = $thisMonthDisbursed > 0 ? ($thisMonthCollected / $thisMonthDisbursed * 100) : 0;
                @endphp
                <div>
                    <p class="text-sm text-gray-500">Collection Rate</p>
                    <div class="flex items-center gap-2">
                        <div class="flex-1 bg-gray-200 rounded-full h-2">
                            <div class="bg-green-500 h-2 rounded-full" style="width: {{ min($collectionRate, 100) }}%"></div>
                        </div>
                        <span class="text-sm font-medium {{ $collectionRate > 80 ? 'text-green-600' : 'text-red-600' }}">
                            {{ number_format($collectionRate, 1) }}%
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
                <a href="{{ route('loans.create') }}" class="block w-full kade-btn-primary text-center">
                    Start New Loan
                </a>
                <a href="{{ route('clients.create') }}" class="block w-full kade-btn-gold text-center">
                    Add New Client
                </a>
                <a href="{{ route('reports.portfolio') }}" class="block w-full kade-btn-outline text-center">
                    Loan Report
                </a>
                <a href="{{ route('reports.collections') }}" class="block w-full kade-btn-outline text-center">
                    Collections Report
                </a>
                <a href="{{ route('reports.par') }}" class="block w-full kade-btn-outline text-center">
                    Risk Report
                </a>
            </div>
        </div>
    </div>
</div>
@endsection