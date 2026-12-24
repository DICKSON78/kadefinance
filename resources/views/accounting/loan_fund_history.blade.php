@extends('layouts.app')

@section('title', 'Loan Fund History - KADEFinance')

@section('content')
<x-page-head icon="ph-clock-counter-clockwise" title="Loan Fund History" subtitle="All loan fund deposits and withdrawals">
    <x-slot:actions>
        <a href="{{ route('accounting.loan_fund') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to Loan Fund</span>
        </a>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    <div class="filter-bar">
        <form method="GET" class="flex flex-wrap items-end gap-4">
            <div class="w-48">
                <label class="form-label">Type</label>
                <x-form.select name="type">
                    <option value="">All Types</option>
                    <option value="Deposit" {{ request('type') === 'Deposit' ? 'selected' : '' }}>Deposit</option>
                    <option value="Withdrawal" {{ request('type') === 'Withdrawal' ? 'selected' : '' }}>Withdrawal</option>
                </x-form.select>
            </div>
            <div class="flex-1 min-w-[200px]">
                <label class="form-label">Account</label>
                <x-form.select name="account_id">
                    <option value="">All Accounts</option>
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}" {{ request('account_id') == $account->id ? 'selected' : '' }}>{{ $account->account_no }} - {{ $account->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <button type="submit" class="kade-btn kade-btn-gold"><i class="ph ph-magnifying-glass"></i> Filter</button>
            @if(request()->has('type') || request()->has('account_id'))
                <a href="{{ route('accounting.loan_fund.history') }}" class="kade-btn kade-btn-outline"><i class="ph ph-x"></i> Reset</a>
            @endif
        </form>
    </div>

    <x-data-card title="Transactions" :count="$transactions->total()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th class="text-right">Amount</th>
                    <th>By</th>
                </tr>
            </thead>
            <tbody>
                @forelse($transactions as $t)
                <tr>
                    <td class="text-gray-500">{{ $t->transaction_date?->format('d M Y') }}</td>
                    <td class="font-semibold" style="color:#2F5D5B;">{{ $t->account?->account_no ?? '—' }}</td>
                    <td>
                        <span class="badge badge-{{ $t->type === 'Deposit' ? 'green' : 'red' }}">{{ $t->type }}</span>
                    </td>
                    <td>{{ $t->description }}</td>
                    <td class="text-right tabular-nums font-semibold">TZS {{ number_format($t->amount) }}</td>
                    <td class="text-gray-500">{{ $t->created_by ?? '—' }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="6">
                        <x-empty icon="ph-clock-counter-clockwise" title="No transactions found" subtitle="No transactions match the selected filters." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>
            <div class="px-6 py-4">
                {{ $transactions->links() }}
            </div>
        </x-slot:footer>
    </x-data-card>
</div>
@endsection