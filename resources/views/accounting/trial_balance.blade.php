@extends('layouts.app')

@section('title', 'Trial Balance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="ph-scales" title="Trial Balance" subtitle="As of {{ now()->format('d M Y') }}">
</x-page-head>

<div class="space-y-6">
    {{-- Summary --}}
    <div class="grid grid-cols-2 gap-4">
        <x-stat-card icon="ph-arrow-line-left" tone="blue" label="Total Debits" value="{{ number_format($totalDebit, 2) }}" />
        <x-stat-card icon="ph-arrow-line-right" tone="green" label="Total Credits" value="{{ number_format($totalCredit, 2) }}" />
    </div>

    @if(abs($totalDebit - $totalCredit) > 0.001)
        <div class="card" style="border-left: 4px solid #8387B7;">
            <div class="card-body flex items-center gap-2 text-amber-700 text-sm font-medium">
                <i class="ph ph-warning"></i>
                Trial balance is <strong>out of balance</strong> by {{ number_format(abs($totalDebit - $totalCredit), 2) }}.
            </div>
        </div>
    @else
        <div class="card" style="border-left: 4px solid #16a34a;">
            <div class="card-body flex items-center gap-2 text-green-700 text-sm font-medium">
                <i class="ph ph-check-circle"></i>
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
                        $net = $account->journal_lines_sum_debit - $account->journal_lines_sum_credit;
                    @endphp
                    <tr>
                        <td class="font-mono font-semibold" style="color:#2F5D5B;">{{ $account->code }}</td>
                        <td>{{ $account->name }}</td>
                        <td class="text-center">
                            <span class="badge badge-gray">{{ ucfirst($account->type) }}</span>
                        </td>
                        <td class="text-right tabular-nums">{{ $account->journal_lines_sum_debit > 0 ? number_format($account->journal_lines_sum_debit, 2) : '—' }}</td>
                        <td class="text-right tabular-nums">{{ $account->journal_lines_sum_credit > 0 ? number_format($account->journal_lines_sum_credit, 2) : '—' }}</td>
                        <td class="text-right tabular-nums font-semibold {{ $net < 0 ? 'text-red-600' : '' }}">
                            {{ number_format($net, 2) }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            <x-empty icon="ph-scales" title="No account activity" subtitle="No account activity found for the selected period." />
                        </td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr style="background: rgba(47,93,91,0.03); font-weight: 700;">
                    <td colspan="3" class="p-3 text-right">Totals</td>
                    <td class="p-3 text-right tabular-nums" style="color:#2F5D5B;">{{ number_format($totalDebit, 2) }}</td>
                    <td class="p-3 text-right tabular-nums" style="color:#2F5D5B;">{{ number_format($totalCredit, 2) }}</td>
                    <td class="p-3 text-right tabular-nums" style="color:#2F5D5B;">{{ number_format($totalDebit - $totalCredit, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </x-data-card>
</div>
@endsection