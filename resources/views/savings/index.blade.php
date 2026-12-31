@extends('layouts.app')

@section('title', 'Savings Accounts - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

<x-page-head icon="ph-piggy-bank" title="Savings Accounts" subtitle="Management of client accounts and deposits">
    <x-slot:actions>
        @can('savings.transact')
        <a href="{{ route('savings.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Open Account
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-piggy-bank" tone="brand" label="Total Accounts" value="{{ number_format($stats['total']) }}" hint2="Of all products" />
    <x-stat-card icon="ph-user-check" tone="green" label="Active" value="{{ number_format($stats['active']) }}" :hint2="$stats['asleep'] > 0 ? number_format($stats['asleep']).' not used for months' : \App\Support\Money::share($stats['active'], $stats['total'], 'of all accounts')" />
    <x-stat-card icon="ph-coins" tone="gold" label="Total Balance" value="TZS {{ number_format($stats['balance']) }}" :hint2="'About '.\App\Support\Money::short($stats['active'] > 0 ? $stats['balance'] / $stats['active'] : 0).' in each'" />
    <x-stat-card icon="ph-percent" tone="blue" label="Interest given" value="TZS {{ number_format($stats['interest_accrued']) }}" hint2="Since the accounts opened" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Account number, client name..." />
        </div>
        <div class="w-48">
            <label class="form-label">Status</label>
            <x-form.select name="status">
                <option value="">All</option>
                <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                <option value="Matured" {{ request('status') === 'Matured' ? 'selected' : '' }}>Matured</option>
                <option value="Unclaimed" {{ request('status') === 'Unclaimed' ? 'selected' : '' }}>Unclaimed</option>
                <option value="Closed" {{ request('status') === 'Closed' ? 'selected' : '' }}>Closed</option>
            </x-form.select>
        </div>
        <div class="w-48"><label class="form-label">Use</label><x-form.select name="sleep"><option value="">All</option><option value="inactive" @selected(request('sleep') === 'inactive')>Inactive, 5 months</option><option value="dormant" @selected(request('sleep') === 'dormant')>Dormant</option></x-form.select></div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="ph ph-magnifying-glass"></i> Filter
        </button>
        @if(request()->has('search') || request()->has('status') || request()->has('sleep'))
            <a href="{{ route('savings.index') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Reset
            </a>
        @endif
    </form>
</div>

<!-- Accounts table -->
@php $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Dormant' => 'gray', 'Closed' => 'red']; @endphp

<x-data-card :rows="$accounts" title="Accounts" :count="$accounts->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th>Product</th>
                <th class="text-right">Balance</th>
                <th class="text-right">Interest given</th>
                <th>Status</th>
                <th>Opened</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($accounts as $account)
            <tr>
                <td class="font-semibold" style="color:#4E5186;">{{ $account->account_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :of="$account->client" />
                        <div>
                            <strong>{{ $account->ownerName() ?: '—' }}</strong>
                            <small>{{ $account->client?->phone ?? '' }}</small>
                        </div>
                    </div>
                </td>
                <td>{{ $account->product?->name ?? '—' }}</td>
                <td class="text-right tabular-nums font-semibold">TZS {{ number_format($account->balance) }}</td>
                <td class="text-right tabular-nums text-gray-500">TZS {{ number_format($account->interest_accrued) }}</td>
                <td><span class="badge badge-{{ $statusMap[$account->status] ?? 'gray' }}">{{ $account->status }}</span>@if($account->is_dormant) <span class="badge badge-amber">Dormant</span>@elseif($account->inactive_since) <span class="badge badge-gray">Inactive</span>@endif</td>
                <td class="text-gray-500">{{ $account->opened_at?->format('d/m/Y') }}</td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('savings.transactions', $account) }}" class="kade-icon-btn kade-icon-btn-blue" title="Transactions">
                            <i class="ph ph-list-bullets"></i>
                        </a>
                        <a href="{{ route('savings.show', $account) }}" class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="ph ph-eye"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="8">
                    <x-empty icon="ph-piggy-bank" title="No savings accounts yet" subtitle='Click "Open Account" to add one.' />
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