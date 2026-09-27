@extends('layouts.app')

@section('title', 'Savings Accounts - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

<x-page-head icon="fa-piggy-bank" title="Savings Accounts" subtitle="Management of client accounts and deposits">
    <x-slot:actions>
        <a href="{{ route('savings.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i> Open Account
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="fa-piggy-bank" tone="brand" label="Total Accounts" value="{{ number_format($stats['total']) }}" />
    <x-stat-card icon="fa-user-check" tone="green" label="Active" value="{{ number_format($stats['active']) }}" />
    <x-stat-card icon="fa-coins" tone="gold" label="Total Balance" value="TZS {{ number_format($stats['balance']) }}" />
    <x-stat-card icon="fa-percent" tone="blue" label="Interest Accrued" value="TZS {{ number_format($stats['interest_accrued']) }}" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="fa-search" type="text" name="search" value="{{ request('search') }}" placeholder="Account number, client name..." />
        </div>
        <div class="w-48">
            <label class="form-label">Status</label>
            <x-form.select name="status">
                <option value="">All</option>
                <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                <option value="Matured" {{ request('status') === 'Matured' ? 'selected' : '' }}>Matured</option>
                <option value="Dormant" {{ request('status') === 'Dormant' ? 'selected' : '' }}>Dormant</option>
                <option value="Closed" {{ request('status') === 'Closed' ? 'selected' : '' }}>Closed</option>
            </x-form.select>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="fas fa-search"></i> Filter
        </button>
        @if(request()->has('search') || request()->has('status'))
            <a href="{{ route('savings.index') }}" class="kade-btn kade-btn-outline">
                <i class="fas fa-times"></i> Reset
            </a>
        @endif
    </form>
</div>

<!-- Accounts table -->
@php $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Dormant' => 'gray', 'Closed' => 'red']; @endphp

<x-data-card title="Accounts" :count="$accounts->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th>Product</th>
                <th class="text-right">Balance</th>
                <th class="text-right">Interest Accrued</th>
                <th>Status</th>
                <th>Opened</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($accounts as $account)
            <tr>
                <td class="font-semibold" style="color:#800020;">{{ $account->account_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$account->client?->full_name ?? ''" tone="gold" />
                        <div>
                            <strong>{{ $account->client?->full_name ?? '—' }}</strong>
                            <small>{{ $account->client?->phone ?? '' }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $account->product?->name ?? '—' }}</td>
                <td class="text-right tabular-nums font-semibold">TZS {{ number_format($account->balance) }}</td>
                <td class="text-right tabular-nums text-gray-500">TZS {{ number_format($account->interest_accrued) }}</td>
                <td><span class="badge badge-{{ $statusMap[$account->status] ?? 'gray' }}">{{ $account->status }}</span></td>
                <td class="text-gray-500">{{ $account->opened_at?->format('d/m/Y') }}</td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('savings.transactions', $account) }}" class="kade-icon-btn kade-icon-btn-blue" title="Transactions">
                            <i class="fas fa-list"></i>
                        </a>
                        <a href="{{ route('savings.show', $account) }}" class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="fas fa-eye"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8">
                    <x-empty icon="fa-piggy-bank" title="No savings accounts yet" subtitle='Click "Open Account" to add one.' />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $accounts->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection