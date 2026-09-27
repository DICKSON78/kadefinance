@extends('layouts.app')

@section('title', 'Trial Balance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-scale-balanced" title="Trial Balance" subtitle="As of {{ now()->format('d M Y') }}">
</x-page-head>

<div class="space-y-6">
    {{-- Summary --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <x-stat-card icon="fa-arrow-left-to-line" tone="blue" label="Total Debits" value="{{ number_format($totalDebit, 2) }}" />
        <x-stat-card icon="fa-arrow-right-to-line" tone="green" label="Total Credits" value="{{ number_format($totalCredit, 2) }}" />
    </div>

    @if(abs($totalDebit - $totalCredit) > 0.001)
        <div class="card" style="border-left: 4px solid #e8b44c;">
            <div class="card-body flex items-center gap-2 text-amber-700 text-sm font-medium">
                <i class="fas fa-triangle-exclamation"></i>
                Trial balance is <strong>out of balance</strong> by {{ number_format(abs($totalDebit - $totalCredit), 2) }}.
            </div>
        </div>
    @else
        <div class="card" style="border-left: 4px solid #16a34a;">
            <div class="card-body flex items-center gap-2 text-green-700 text-sm font-medium">
                <i class="fas fa-check-circle"></i>
                Trial balance is in balance.
            </div>
        </div>
    @endif

    {{-- Accounts Table --}}
    <x-data-card title="Accounts" :count="$accounts->count()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Account</th>
                    <th class="text-center">Type</th>
                    <th class="text-right">Debit</th>
                    <th class="text-right">Credit</th>
                    <th class="text-right">Net Balance</th>
                </tr>
            </thead>
            <tbody>
                @forelse($accounts as $account)
                    @php
                        $net = $account->total_debits - $account->total_credits;
                    @endphp
                    <tr>
                        <td class="font-mono font-semibold" style="color:#800020;">{{ $account->code }}</td>
                        <td>{{ $account->name }}</td>
                        <td class="text-center">
                            <span class="badge badge-gray">{{ ucfirst($account->type) }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ $account->total_debits > 0 ? number_format($account->total_debits, 2) : '—' }}</td>
                        <td class="text-right tabular-nums">{{ $account->total_credits > 0 ? number_format($account->total_credits, 2) : '—' }}</td>
                        <td class="text-right tabular-nums font-semibold {{ $net < 0 ? 'text-red-600' : '' }}">
                            {{ number_format($net, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-empty icon="fa-scale-balanced" title="No account activity" subtitle="No account activity found for the selected period." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                    <td colspan="3" class="p-3 text-right">Totals</td>
                    <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($totalDebit, 2) }}</td>
                    <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($totalCredit, 2) }}</td>
                    <td class="p-3 text-right tabular-nums" style="color:#800020;">{{ number_format($totalDebit - $totalCredit, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </x-data-card>
</div>
@endsection