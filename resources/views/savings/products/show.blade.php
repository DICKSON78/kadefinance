@extends('layouts.app')
@section('title', $product->name.' - KADEFinance')
@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

@php
    $types = ['savings' => 'Regular savings', 'fixed_deposit' => 'Fixed deposit', 'recurring_deposit' => 'Recurring deposit'];
    $statusTone = ['Active' => 'green', 'Matured' => 'amber', 'Dormant' => 'gray', 'Closed' => 'red'];
    $money = fn ($amount, string $none) => (float) $amount > 0 ? 'TZS '.number_format($amount) : $none;
@endphp
<x-page-head :title="e($product->name)" :subtitle="e(($types[$product->type] ?? 'Savings').($product->code ? ' · '.$product->code : ''))">
    <x-slot:actions>
        <a href="{{ route('savings.products') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> All products</a>
        @can('savings.products')
            <a href="{{ route('savings.products.edit', $product) }}" class="kade-btn kade-btn-primary"><i class="ph ph-pencil-simple"></i> Edit</a>
        @endcan
    </x-slot:actions>
</x-page-head>

@unless($product->is_active)
    <div class="notice notice-warning">This product is inactive.</div>
@endunless

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-percent" label="Interest a year" value="{{ (float) $product->interest_rate }}%" />
    <x-stat-card icon="ph-users" label="Accounts" value="{{ number_format($product->accounts_count) }}" />
    <x-stat-card icon="ph-check-circle" label="Active accounts" value="{{ number_format($product->active_accounts_count) }}" />
    <x-stat-card icon="ph-wallet" label="Total balance" value="TZS {{ number_format($product->accounts_sum_balance ?? 0) }}" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <x-terms title="Interest" :items="[
        'Rate' => (float) $product->interest_rate.'% a year',
        'Posted' => ucfirst($product->interest_posting_frequency ?? 'monthly'),
        'Balance needed to earn it' => $money($product->min_balance_for_interest, 'Any balance'),
        'Days counted in a year' => $product->days_in_year ?: 365,
    ]" />
    <x-terms title="Deposits and balance" :items="[
        'Minimum deposit' => $money($product->min_deposit, 'None'),
        'Minimum balance' => $money($product->min_balance, 'None'),
        'Lock-in' => $product->lock_in_period_days > 0 ? $product->lock_in_period_days.' days' : 'None',
    ]" />
    <x-terms title="Withdrawals" :items="[
        'Minimum each time' => $money($product->min_withdrawal, 'None'),
        'Most in a day' => $money($product->max_withdrawal_per_day, 'No limit'),
        'Times a day' => $product->withdrawal_limit_count > 0 ? $product->withdrawal_limit_count : 'No limit',
    ]" />
</div>

<x-data-card title="Accounts" :count="$accounts->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th class="text-right">Balance</th>
                <th>Status</th>
                <th>Opened</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($accounts as $account)
                <tr>
                    <td class="font-semibold" style="color:#2F5D5B;">{{ $account->account_no }}</td>
                    <td>{{ $account->client?->full_name ?? '—' }}</td>
                    <td class="text-right tabular-nums font-semibold whitespace-nowrap">TZS {{ number_format($account->balance) }}</td>
                    <td><span class="badge badge-{{ $statusTone[$account->status] ?? 'gray' }}">{{ $account->status }}</span></td>
                    <td class="text-gray-500">{{ $account->opened_at?->format('d M Y') }}</td>
                    <td class="text-right"><a href="{{ route('savings.show', $account) }}" class="kade-icon-btn kade-icon-btn-brand" title="View account" aria-label="View account {{ $account->account_no }}"><i class="ph ph-eye"></i></a></td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty icon="ph-piggy-bank" title="No accounts on this product yet" /></td></tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $accounts->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection
