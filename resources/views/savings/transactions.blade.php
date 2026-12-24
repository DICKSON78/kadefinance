@extends('layouts.app')

@section('title', 'Transactions - ' . $account->account_no . ' - KADEFinance')

@section('content')
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Dormant' => 'gray', 'Closed' => 'red'];
@endphp
<x-page-head icon="ph-list-bullets" title="Account Transactions" subtitle="{{ $account->account_no }} · {{ $account->client?->full_name ?? '—' }}">
    <x-slot:actions>
        <a href="{{ route('savings.show', $account) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to Account</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Summary -->
<div class="grid grid-cols-2 sm:grid-cols-3 gap-4 mb-6">
    <x-stat-card icon="ph-wallet" tone="brand" label="Balance" value="TZS {{ number_format($account->balance) }}" />
    <x-stat-card icon="ph-arrow-down" tone="green" label="Total Deposits" value="TZS {{ number_format($account->transactions->where('type', 'Deposit')->sum('amount')) }}" />
    <x-stat-card icon="ph-arrow-up" tone="red" label="Total Withdrawals" value="TZS {{ number_format($account->transactions->where('type', 'Withdrawal')->sum('amount')) }}" />
</div>

<!-- Filter -->
<div class="filter-bar">
    <div class="w-48">
        <label class="form-label">Transaction Type</label>
        <x-form.select id="txTypeFilter">
            <option value="">All</option>
            <option value="Deposit">Deposit</option>
            <option value="Withdrawal">Withdrawal</option>
        </x-form.select>
    </div>
    <div class="flex-1 min-w-[200px]">
        <label class="form-label">Search</label>
        <x-form.input icon="ph-magnifying-glass" type="text" id="txSearch" placeholder="Reference, description..." />
    </div>
</div>

<x-data-card title="Transactions" :count="$account->transactions->count()">
    <table class="kade-table" id="txTable">
        <thead>
            <tr>
                <th>Reference</th>
                <th>Type</th>
                <th>Description</th>
                <th class="text-right">Balance Before</th>
                <th class="text-right">Amount</th>
                <th class="text-right">Balance After</th>
                <th>Date</th>
            </tr>
        </thead>
        <tbody>
            @forelse($account->transactions as $tx)
            <tr data-type="{{ $tx->type }}">
                <td class="font-semibold" style="color:#2F5D5B;">{{ $tx->reference }}</td>
                <td>
                    <span class="badge badge-{{ $tx->type === 'Deposit' ? 'green' : 'red' }}">
                        <i class="ph ph-{{ $tx->type === 'Deposit' ? 'arrow-down' : 'arrow-up' }}"></i>
                        {{ $tx->type }}
                    </span>
                </td>
                <td class="text-gray-500">{{ $tx->description }}</td>
                <td class="text-right tabular-nums">TZS {{ number_format($tx->balance_before) }}</td>
                <td class="text-right tabular-nums font-semibold {{ $tx->type === 'Deposit' ? 'text-emerald-600' : 'text-red-600' }}">
                    {{ $tx->type === 'Deposit' ? '+' : '-' }} TZS {{ number_format($tx->amount) }}
                </td>
                <td class="text-right tabular-nums">TZS {{ number_format($tx->balance_after) }}</td>
                <td class="text-gray-500">{{ $tx->created_at?->format('d M Y H:i') }}</td>
            </tr>
            @empty
            <tr id="txEmpty">
                <td colspan="7">
                    <x-empty icon="ph-receipt" title="No transactions" subtitle="No transactions have been recorded for this account." />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
</x-data-card>

@push('scripts')
<script>
    const typeFilter = document.getElementById('txTypeFilter');
    const searchInput = document.getElementById('txSearch');
    const rows = document.querySelectorAll('#txTable tbody tr[data-type]');

    const applyFilters = () => {
        const type = typeFilter.value;
        const term = searchInput.value.toLowerCase();
        let visible = 0;
        rows.forEach(row => {
            const typeMatch = !type || row.dataset.type === type;
            const textMatch = row.textContent.toLowerCase().includes(term);
            const show = typeMatch && textMatch;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });
        let emptyRow = document.getElementById('txEmpty');
        if (!emptyRow && visible === 0) {
            emptyRow = document.createElement('tr');
            emptyRow.id = 'txEmpty';
            emptyRow.innerHTML = '<td colspan="7" class="text-center py-10"><p class="text-gray-400">No transactions match the filters.</p></td>';
            document.querySelector('#txTable tbody').appendChild(emptyRow);
        }
        if (emptyRow) emptyRow.style.display = visible === 0 ? '' : 'none';
    };

    typeFilter.addEventListener('change', applyFilters);
    searchInput.addEventListener('input', applyFilters);
</script>
@endpush
@endsection