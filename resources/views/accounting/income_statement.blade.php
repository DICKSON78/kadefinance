@extends('layouts.app')

@section('title', 'Income Statement')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-chart-line" title="Income Statement" subtitle="For the period {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}">
</x-page-head>

<div class="space-y-6">
    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <x-stat-card icon="fa-arrow-trend-up" tone="green" label="Total Income" value="{{ number_format($totalIncome, 2) }}" />
        <x-stat-card icon="fa-arrow-trend-down" tone="red" label="Total Expenses" value="{{ number_format($totalExpenses, 2) }}" />
        <x-stat-card icon="fa-coins" tone="gold" label="Net Income" value="{{ number_format($netIncome, 2) }}" />
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        {{-- Income Section --}}
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-bold text-gray-900 flex-1">Income</h3>
                <span class="text-sm font-semibold tabular-nums text-green-600">{{ number_format($totalIncome, 2) }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($income as $account)
                            <tr>
                                <td>
                                    <span class="font-mono text-sm text-gray-500">{{ $account->code }}</span>
                                    <span class="text-gray-800">{{ $account->name }}</span>
                                </td>
                                <td class="text-right tabular-nums text-green-700">{{ number_format($account->balance, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2">
                                    <x-empty icon="fa-arrow-trend-up" title="No income recorded" subtitle="No income recorded in this period." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                            <td class="p-3">Total Income</td>
                            <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($totalIncome, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Expense Section --}}
        <div class="card">
            <div class="card-header">
                <h3 class="text-lg font-bold text-gray-900 flex-1">Expenses</h3>
                <span class="text-sm font-semibold tabular-nums text-red-600">{{ number_format($totalExpenses, 2) }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th class="text-right">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($expenses as $account)
                            <tr>
                                <td>
                                    <span class="font-mono text-sm text-gray-500">{{ $account->code }}</span>
                                    <span class="text-gray-800">{{ $account->name }}</span>
                                </td>
                                <td class="text-right tabular-nums text-red-700">{{ number_format($account->balance, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2">
                                    <x-empty icon="fa-arrow-trend-down" title="No expenses recorded" subtitle="No expenses recorded in this period." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                            <td class="p-3">Total Expenses</td>
                            <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($totalExpenses, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    {{-- Net Income Summary --}}
    <div class="card">
        <div class="card-body relative" style="background: rgba(232,180,76,0.08);">
            <div class="flex items-center justify-between">
                <p class="font-semibold text-lg">Net {{ $netIncome >= 0 ? 'Income' : 'Loss' }}</p>
                <p class="text-2xl font-bold font-mono tabular-nums" style="color: #800020;">{{ number_format($netIncome, 2) }}</p>
            </div>
        </div>
    </div>
</div>
@endsection