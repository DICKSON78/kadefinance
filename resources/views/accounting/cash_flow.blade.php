@extends('layouts.app')

@section('title', 'Cash Flow Statement - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-money-bill-wave" title="Cash Flow Statement" subtitle="Movements of cash & bank from posted journals · classified operating/investing/financing">
    <x-slot:actions>
        <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="fas fa-print"></i> Print</button>
    </x-slot:actions>
</x-page-head>

<div class="filter-bar mb-6">
    <form method="GET" action="{{ route('accounting.cash_flow') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div><label class="form-label">From</label><x-form.input type="date" name="from" value="{{ $from }}" /></div>
        <div><label class="form-label">To</label><x-form.input type="date" name="to" value="{{ $to }}" /></div>
        <div class="flex items-end"><button type="submit" class="kade-btn"><i class="fas fa-filter"></i> Apply</button></div>
    </form>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="fa-door-open" tone="brand" label="Opening Cash & Bank" value="{{ number_format($opening, 2) }}" />
    <x-stat-card :icon="$net >= 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down'" :tone="$net >= 0 ? 'green' : 'red'" label="Net Change" value="{{ number_format($net, 2) }}" />
    <x-stat-card icon="fa-door-closed" tone="brand" label="Closing Cash & Bank" value="{{ number_format($closing, 2) }}" />
    <x-stat-card icon="fa-clock" tone="gold" label="Point-in-time" value="{{ $from ?? 'start' }} → {{ $to }}" />
</div>

<div class="space-y-6 mb-6">
    @foreach([['Operating', $sections['Operating'], $sections['OperatingTotal']], ['Investing', $sections['Investing'], $sections['InvestingTotal']], ['Financing', $sections['Financing'], $sections['FinancingTotal']]] as [$label, $rows, $total])
        <x-section icon="{{ $label === 'Operating' ? 'fa-shop' : ($label === 'Investing' ? 'fa-chart-pie' : 'fa-hand-holding-dollar') }}" :title="$label.' Activities'">
            <x-slot:actions>
                <span class="text-sm font-semibold tabular-nums {{ $total >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ number_format($total, 2) }}</span>
            </x-slot:actions>
            <table class="kade-table">
                <thead><tr><th>Date</th><th>Journal No</th><th>Description</th><th class="text-right">Amount</th></tr></thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td class="whitespace-nowrap">{{ $row->date }}</td>
                            <td class="font-semibold" style="color:#800020;">{{ $row->journal_no }}</td>
                            <td>{{ $row->description }}</td>
                            <td class="text-right tabular-nums font-semibold {{ $row->amount >= 0 ? 'text-green-700' : 'text-red-600' }}">
                                {{ $row->amount >= 0 ? '+' : '−' }}{{ number_format(abs($row->amount), 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4">
                                <x-empty icon="fa-money-bill-wave" title="No cash movements" subtitle="No cash movements classified here in range." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                        <td colspan="3" class="p-3 text-right text-gray-500">Net {{ $label }} cash flow</td>
                        <td class="p-3 text-right tabular-nums {{ $total >= 0 ? 'text-green-700' : 'text-red-600' }}">{{ number_format($total, 2) }}</td>
                    </tr>
                </tfoot>
            </table>
        </x-section>
    @endforeach
</div>

<p class="text-xs text-gray-400 px-1">Classification method: each cash movement is grouped by the counter-account of its journal entry — Income/Expense → Operating, Loan portfolio & non-current assets → Investing, Equity & member deposits → Financing.</p>

<style media="print">.kade-btn { display: none; }</style>
@endsection