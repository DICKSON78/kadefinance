@extends('layouts.app')

@section('title', 'Balance Sheet')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="ph-scales" title="Balance Sheet" subtitle="As of {{ now()->format('d M Y') }}">
</x-page-head>

<div class="space-y-6">
    {{-- Totals Summary --}}
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        <x-stat-card icon="ph-buildings" tone="blue" label="Total Assets" value="{{ number_format($totalAssets, 2) }}" />
        <x-stat-card icon="ph-credit-card" tone="red" label="Total Liabilities" value="{{ number_format($totalLiabilities, 2) }}" />
        <x-stat-card icon="ph-scales" tone="purple" label="Total Equity" value="{{ number_format($totalEquity, 2) }}" />
    </div>

    {{-- Assets, Liabilities, Equity --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        {{-- Assets --}}
        <div class="card" style="border-top: 3px solid #2F5D5B;">
            <div class="card-header">
                <h3 class="text-lg font-bold text-gray-900">Assets</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th class="text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($assets as $account)
                            <tr>
                                <td>
                                    <span class="font-mono text-sm text-gray-500">{{ $account->code }}</span>
                                    <span class="text-gray-800">{{ $account->name }}</span>
                                </td>
                                <td class="text-right tabular-nums">{{ number_format($account->balance, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2">
                                    <x-empty icon="ph-buildings" title="No assets" subtitle="No asset accounts to display." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr style="background: rgba(47,93,91,0.03); font-weight: 700;">
                            <td class="p-3">Total Assets</td>
                            <td class="p-3 text-right tabular-nums" style="color:#2F5D5B;">{{ number_format($totalAssets, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Liabilities --}}
        <div class="card" style="border-top: 3px solid #8387B7;">
            <div class="card-header">
                <h3 class="text-lg font-bold text-gray-900">Liabilities</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th class="text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($liabilities as $account)
                            <tr>
                                <td>
                                    <span class="font-mono text-sm text-gray-500">{{ $account->code }}</span>
                                    <span class="text-gray-800">{{ $account->name }}</span>
                                </td>
                                <td class="text-right tabular-nums">{{ number_format($account->balance, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2">
                                    <x-empty icon="ph-credit-card" title="No liabilities" subtitle="No liability accounts to display." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr style="background: rgba(47,93,91,0.03); font-weight: 700;">
                            <td class="p-3">Total Liabilities</td>
                            <td class="p-3 text-right tabular-nums" style="color:#2F5D5B;">{{ number_format($totalLiabilities, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        {{-- Equity --}}
        <div class="card" style="border-top: 3px solid #2F5D5B;">
            <div class="card-header">
                <h3 class="text-lg font-bold text-gray-900">Equity</h3>
            </div>
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Account</th>
                            <th class="text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($equity as $account)
                            <tr>
                                <td>
                                    <span class="font-mono text-sm text-gray-500">{{ $account->code }}</span>
                                    <span class="text-gray-800">{{ $account->name }}</span>
                                </td>
                                <td class="text-right tabular-nums">{{ number_format($account->balance, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="2">
                                    <x-empty icon="ph-scales" title="No equity accounts" subtitle="No equity accounts to display." />
                                </td>
                            </tr>
                        @endforelse
                        @if($currentEarnings != 0)
                            <tr>
                                <td><span class="text-gray-800">Current earnings (income less expenses)</span></td>
                                <td class="text-right tabular-nums">{{ number_format($currentEarnings, 2) }}</td>
                            </tr>
                        @endif
                    </tbody>
                    <tfoot>
                        <tr style="background: rgba(47,93,91,0.03); font-weight: 700;">
                            <td class="p-3">Total Equity</td>
                            <td class="p-3 text-right tabular-nums" style="color:#2F5D5B;">{{ number_format($totalEquity, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    {{-- Accounting Equation --}}
    @php
        $balanced = abs(($totalAssets) - ($totalLiabilities + $totalEquity)) < 0.01;
    @endphp
    <div class="card" style="border-left: 4px solid {{ $balanced ? '#16a34a' : '#8387B7' }};">
        <div class="card-body flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2 text-sm font-medium {{ $balanced ? 'text-green-700' : 'text-amber-700' }}">
                <i class="ph {{ $balanced ? 'ph-check-circle' : 'ph-warning' }}"></i>
                {{ $balanced ? 'Assets = Liabilities + Equity — balance sheet balances.' : 'Assets ≠ Liabilities + Equity — balance sheet is out of balance.' }}
            </div>
            @if(!$balanced)
                <p class="text-sm text-gray-600">Difference: {{ number_format(abs($totalAssets - ($totalLiabilities + $totalEquity)), 2) }}</p>
            @endif
        </div>
    </div>
</div>
@endsection