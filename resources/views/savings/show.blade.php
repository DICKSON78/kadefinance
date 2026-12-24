@extends('layouts.app')

@section('title', 'Account ' . $account->account_no . ' - KADEFinance')

@section('content')
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Dormant' => 'gray', 'Closed' => 'red'];
    $dailyDeposits = $account->transactions->where('type', 'Deposit')->sum('amount');
    $dailyWithdrawals = $account->transactions->where('type', 'Withdrawal')->sum('amount');
    $todayWithdrawals = $account->transactions
        ->where('type', 'Withdrawal')
        ->where('created_at', '>=', now()->startOfDay())
        ->sum('amount');
@endphp

<x-page-head icon="ph-piggy-bank" title="Account {{ $account->account_no }}" subtitle="{{ $account->client?->full_name ?? '—' }}">
    <x-slot:actions>
        @if($account->status === 'Active' && auth()->user()->can('savings.transact'))
            <button onclick="openModal('depositModal')" class="kade-btn kade-btn-gold">
                <i class="ph ph-arrow-down"></i> Deposit
            </button>
            <button onclick="openModal('withdrawModal')" class="kade-btn kade-btn-primary">
                <i class="ph ph-arrow-up"></i> Withdraw
            </button>
        @endif
        <a href="{{ route('savings.transactions', $account) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-list-bullets"></i> All Transactions
        </a>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar mb-6" style="background:#fef2f2; border-color:#fecaca;">
        <div class="flex items-start gap-3">
            <i class="ph ph-warning mt-0.5" style="color:#dc2626;"></i>
            <div>
                <p class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</p>
                <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
                    @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

<!-- Status hero -->
<div class="hero-card mb-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar"><i class="ph ph-piggy-bank"></i></div>
        <div class="flex-1">
            <p class="hero-subtitle mb-1">{{ strtoupper($account->status) }} SAVINGS ACCOUNT</p>
            <h2 class="hero-title">{{ $account->account_no }}</h2>
            <div class="hero-meta">
                <span><i class="ph ph-user"></i> {{ $account->client?->full_name ?? '—' }}</span>
                <span><i class="ph ph-package"></i> {{ $account->product?->name ?? '—' }}</span>
                <span><i class="ph ph-calendar-blank"></i> {{ $account->opened_at?->format('d M Y') }}</span>
                <span><i class="ph ph-phone"></i> {{ $account->client?->phone ?? '—' }}</span>
            </div>
        </div>
        <div class="hero-actions flex items-center gap-2">
            <span class="badge badge-{{ $statusMap[$account->status] ?? 'gray' }}">{{ $account->status }}</span>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-wallet" tone="brand" label="Balance" value="TZS {{ number_format($account->balance) }}" />
    <x-stat-card icon="ph-percent" tone="blue" label="Interest Accrued" value="TZS {{ number_format($account->interest_accrued) }}" />
    <x-stat-card icon="ph-arrow-down" tone="green" label="Total Deposits" value="TZS {{ number_format($dailyDeposits) }}" />
    <x-stat-card icon="ph-arrow-up" tone="red" label="Total Withdrawals" value="TZS {{ number_format($dailyWithdrawals) }}" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Account details -->
    <div class="lg:col-span-1 space-y-6">
        <x-section icon="ph-info" title="Account Details" subtitle="Account and client information">
            <x-show-row icon="ph-user" tone="brand" label="Client" value="{{ $account->client?->full_name ?? '—' }}" />
            <x-show-row icon="ph-phone" tone="green" label="Phone" value="{{ $account->client?->phone ?? '—' }}" />
            <x-show-row icon="ph-package" tone="gold" label="Product" value="{{ $account->product?->name ?? '—' }}" />
            <x-show-row icon="ph-percent" tone="blue" label="Interest Rate" value="{{ number_format($account->interest_rate ?? 0, 2) }}%" />
            <x-show-row icon="ph-calendar-check" tone="green" label="Opened" value="{{ $account->opened_at?->format('d M Y') }}" />
            <x-show-row icon="ph-calendar-dot" tone="blue" label="Maturity" value="{{ $account->maturity_date?->format('d M Y') ?? '—' }}" />
            <x-show-row icon="ph-clock" tone="amber" label="Tenor (Days)" value="{{ $account->tenor_days ?? '—' }}" />
            <x-show-row icon="ph-coins" tone="brand" label="Maturity Amount" value="{{ $account->maturity_amount ? 'TZS ' . number_format($account->maturity_amount) : '—' }}" />
            <x-show-row icon="ph-arrow-clockwise" tone="gray" label="Auto Renewal" value="{{ $account->auto_renewal ? 'Yes' : 'No' }}" />
        </x-section>

        <x-section icon="ph-scales" title="Product Terms" subtitle="Rules and limits of the selected product">
            <x-show-row icon="ph-arrow-down" tone="green" label="Minimum Deposit" value="{{ $account->product?->min_deposit ? 'TZS ' . number_format($account->product->min_deposit) : '—' }}" />
            <x-show-row icon="ph-arrow-up" tone="red" label="Minimum Withdrawal" value="{{ $account->product?->min_withdrawal ? 'TZS ' . number_format($account->product->min_withdrawal) : '—' }}" />
            <x-show-row icon="ph-prohibit" tone="amber" label="Maximum Withdrawal/day" value="{{ $account->product?->max_withdrawal_per_day ? 'TZS ' . number_format($account->product->max_withdrawal_per_day) : '—' }}" />
            <x-show-row icon="ph-stack" tone="brand" label="Min Balance for Interest" value="{{ $account->product?->min_balance_for_interest ? 'TZS ' . number_format($account->product->min_balance_for_interest) : '—' }}" />
            <x-show-row icon="ph-chart-line-up" tone="blue" label="Interest Frequency" value="{{ ucfirst($account->product?->interest_frequency ?? '—') }}" />
            <x-show-row icon="ph-calendar-blank" tone="gold" label="Interest Posting" value="{{ ucfirst($account->product?->interest_posting_frequency ?? '—') }}" />
        </x-section>
    </div>

    <!-- Recent transactions -->
    <div class="lg:col-span-2">
        <x-data-card title="Recent Transactions" :count="$account->transactions->take(15)->count()">
            <x-slot:actions>
                <a href="{{ route('savings.transactions', $account) }}" class="text-sm font-medium" style="color:#2F5D5B;">View all →</a>
            </x-slot:actions>

            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Reference</th>
                        <th>Type</th>
                        <th>Description</th>
                        <th class="text-right">Amount</th>
                        <th class="text-right">Balance After</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $recent = $account->transactions->take(15);
                    @endphp
                    @forelse($recent as $tx)
                    <tr>
                        <td class="font-semibold" style="color:#2F5D5B;">{{ $tx->reference }}</td>
                        <td>
                            <span class="badge badge-{{ $tx->type === 'Deposit' ? 'green' : 'red' }}">
                                <i class="ph ph-{{ $tx->type === 'Deposit' ? 'arrow-down' : 'arrow-up' }}"></i>
                                {{ $tx->type }}
                            </span>
                        </td>
                        <td class="text-gray-500">{{ $tx->description }}</td>
                        <td class="text-right tabular-nums font-semibold {{ $tx->type === 'Deposit' ? 'text-emerald-600' : 'text-red-600' }}">
                            {{ $tx->type === 'Deposit' ? '+' : '-' }} TZS {{ number_format($tx->amount) }}
                        </td>
                        <td class="text-right tabular-nums">TZS {{ number_format($tx->balance_after) }}</td>
                        <td class="text-gray-500">{{ $tx->created_at?->format('d M Y H:i') }}</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6">
                            <x-empty icon="ph-receipt" title="No transactions yet" subtitle="Transactions will appear here once recorded." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </x-data-card>
    </div>
</div>

@can('savings.transact')
<!-- Deposit modal -->
<x-modal id="depositModal" icon="ph-arrow-down" title="Receive Deposit" subtitle="Current balance: TZS {{ number_format($account->balance) }}">
    <form action="{{ route('savings.deposit', $account) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Amount (TZS) <span class="text-red-500">*</span></label>
            <x-form.input type="number" name="amount" min="500" step="500" required placeholder="0" />
            <p class="text-xs text-gray-400 mt-1">Minimum amount: TZS 500</p>
        </div>
        <div>
            <label class="form-label">Description</label>
            <x-form.input type="text" name="description" placeholder="e.g. Member contribution..." />
        </div>
        <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
            <input type="hidden" name="product_deposit" value="0">
            <input type="checkbox" name="product_deposit" value="1" class="rounded" style="accent-color:#2F5D5B">
            This deposit is a product deposit (product contribution)
        </label>
        <div class="flex items-center justify-end gap-3 pt-2">
            <button type="button" onclick="closeModal('depositModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save Deposit
            </button>
        </div>
    </form>
</x-modal>

<!-- Withdraw modal -->
<x-modal id="withdrawModal" icon="ph-arrow-up" title="Savings Withdrawal" subtitle="Today's withdrawals: TZS {{ number_format($todayWithdrawals) }}">
    <form action="{{ route('savings.withdraw', $account) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Amount (TZS) <span class="text-red-500">*</span></label>
            <x-form.input type="number" name="amount" min="500" step="500" required placeholder="0" />
            <p class="text-xs text-gray-400 mt-1">
                Min: TZS {{ number_format($account->product?->min_withdrawal ?? 500) }} ·
                Max per day: {{ (float) $account->product?->max_withdrawal_per_day ? 'TZS ' . number_format($account->product->max_withdrawal_per_day) : 'no limit' }}
            </p>
        </div>
        <div>
            <label class="form-label">Description</label>
            <x-form.input type="text" name="description" placeholder="e.g. Withdrawal for medical expenses..." />
        </div>
        <div class="flex items-center justify-end gap-3 pt-2">
            <button type="button" onclick="closeModal('withdrawModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">
                <i class="ph ph-floppy-disk"></i> Save Withdrawal
            </button>
        </div>
    </form>
</x-modal>
@endcan
@endsection
