@extends('layouts.app')

@section('title', 'Fixed Deposits - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

<x-page-head icon="ph-clock" title="Fixed Deposits" :subtitle="request()->boolean('ending') ? 'Ended or ending this week, to be paid back' : 'Management of fixed deposits and their interest'">
    <x-slot:actions>
        @if(request()->boolean('ending'))<a href="{{ route('savings.fixed_deposits') }}" class="kade-btn kade-btn-outline"><i class="ph ph-list"></i> Show all</a>@endif
        @can('savings.transact')
        <a href="{{ route('savings.fixed_deposits.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i>
            <span>Open Fixed Deposit</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-clock" tone="brand" label="Total" value="{{ number_format($stats['total']) }}" hint2="Since the start" />
    <x-stat-card icon="ph-user-check" tone="green" label="Active/Matured" value="{{ number_format($stats['active']) }}" :hint2="\App\Support\Money::share($stats['active'], $stats['total'], 'of all deposits')" />
    <x-stat-card icon="ph-coins" tone="gold" label="Total Principal" value="TZS {{ number_format($stats['principal']) }}" hint2="Put in by clients" />
    <x-stat-card icon="ph-percent" tone="blue" label="Expected Interest" value="TZS {{ number_format($stats['expected_interest']) }}" :hint2="\App\Support\Money::share($stats['expected_interest'], $stats['principal'], 'of the principal')" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Deposit number, client name..." />
        </div>
        <div class="w-48">
            <label class="form-label">Status</label>
            <x-form.select name="status">
                <option value="">All</option>
                <option value="Active" {{ request('status') === 'Active' ? 'selected' : '' }}>Active</option>
                <option value="Matured" {{ request('status') === 'Matured' ? 'selected' : '' }}>Matured</option>
                <option value="Closed" {{ request('status') === 'Closed' ? 'selected' : '' }}>Closed</option>
            </x-form.select>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="ph ph-magnifying-glass"></i> Filter
        </button>
        @if(request()->has('search') || request()->has('status'))
            <a href="{{ route('savings.fixed_deposits') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Reset
            </a>
        @endif
    </form>
</div>

<!-- Deposits table -->
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red'];
@endphp

<x-data-card :rows="$deposits" title="Fixed Deposits" :count="$deposits->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th class="text-right">Principal</th>
                <th>Interest</th>
                <th>Tenor</th>
                <th>Start</th>
                <th>Maturity</th>
                <th class="text-right">Maturity Amount</th>
                <th>Status</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($deposits as $deposit)
            <tr>
                <td class="font-semibold" style="color:#4E5186;">{{ $deposit->deposit_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :of="$deposit->client" />
                        <div>
                            <strong>{{ $deposit->client?->full_name ?? '—' }}</strong>
                            <small>{{ $deposit->client?->phone ?? '' }}</small>
                        </div>
                    </div>
                </td>
                <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($deposit->principal_amount) }}</td>
                <td class="text-right tabular-nums">{{ number_format($deposit->interest_rate, 2) }}%</td>
                <td>{{ number_format($deposit->tenor_days) }} days</td>
                <td class="text-gray-500">{{ $deposit->start_date?->format('d M Y') }}</td>
                <td class="text-gray-500">{{ $deposit->maturity_date?->format('d M Y') }}</td>
                <td class="text-right tabular-nums font-semibold" style="color:#4E5186;">TZS {{ number_format($deposit->maturity_amount) }}</td>
                <td>
                    <span class="badge badge-{{ $statusMap[$deposit->status] ?? 'gray' }}">{{ $deposit->status }}</span>
                </td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('savings.fixed_deposits.show', $deposit) }}" class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="ph ph-eye"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10">
                    <x-empty icon="ph-clock" title="No fixed deposits yet" subtitle='Click "Open Fixed Deposit" to add one.' />
                </td>
            </tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $deposits->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection