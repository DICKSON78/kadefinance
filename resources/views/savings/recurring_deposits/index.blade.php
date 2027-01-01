@extends('layouts.app')

@section('title', 'Recurring Deposits - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

<x-page-head icon="ph-calendar-blank" title="Recurring Deposits" :subtitle="request()->boolean('ending') ? 'Ended or ending this week, to be paid back' : 'Deposits to build wealth through regular contributions'">
    <x-slot:actions>
        @if(request()->boolean('ending'))<a href="{{ route('savings.recurring_deposits') }}" class="kade-btn kade-btn-outline"><i class="ph ph-list"></i> Show all</a>@endif
        @can('savings.transact')
        <a href="{{ route('savings.recurring_deposits.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i>
            <span>Open Deposit</span>
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<!-- Stats -->
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-calendar-blank" tone="brand" label="Total" value="{{ number_format($stats['total']) }}" hint2="Since the start" />
    <x-stat-card icon="ph-user-check" tone="green" label="Active" value="{{ number_format($stats['active']) }}" :hint2="\App\Support\Money::share($stats['active'], $stats['total'], 'of all deposits')" />
    <x-stat-card icon="ph-hand-coins" label="Paid in each time" value="TZS {{ number_format($stats['each']) }}" hint2="By active deposits" />
    <x-stat-card icon="ph-coins" tone="gold" label="Total Balance" value="TZS {{ number_format($stats['balance']) }}" hint2="Saved so far" />
</div>

<!-- Filters -->
<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Deposit number, client name..." />
        </div>
        <button type="submit" class="kade-btn kade-btn-gold">
            <i class="ph ph-magnifying-glass"></i> Filter
        </button>
        @if(request()->has('search'))
            <a href="{{ route('savings.recurring_deposits') }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-x"></i> Reset
            </a>
        @endif
    </form>
</div>

<!-- Deposits table -->
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red'];
@endphp

<x-data-card :rows="$deposits" title="Recurring Deposits" :count="$deposits->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th class="text-right">Monthly Contribution</th>
                <th>Interest</th>
                <th>Installment Progress</th>
                <th class="text-right">Balance</th>
                <th>Start</th>
                <th>Maturity</th>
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
                <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($deposit->installment_amount) }}</td>
                <td class="text-right tabular-nums">{{ number_format($deposit->interest_rate, 2) }}%</td>
                <td>
                    @php
                        $total = $deposit->total_installments ?: 1;
                        $pct = round($deposit->paid_installments / $total * 100);
                    @endphp
                    <div class="flex items-center gap-2 min-w-[120px]">
                        <div class="flex-1 h-2 rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full" style="width: {{ $pct }}%; background:#6E72A8;"></div>
                        </div>
                        <span class="text-xs font-semibold text-gray-600">{{ $pct }}%</span>
                    </div>
                    <p class="text-xs text-gray-400 mt-1">{{ number_format($deposit->paid_installments) }} / {{ number_format($deposit->total_installments) }}</p>
                </td>
                <td class="text-right tabular-nums font-semibold" style="color:#4E5186;">TZS {{ number_format($deposit->balance) }}</td>
                <td class="text-gray-500">{{ $deposit->start_date?->format('d M Y') }}</td>
                <td class="text-gray-500">{{ $deposit->maturity_date?->format('d M Y') }}</td>
                <td>
                    <span class="badge badge-{{ $statusMap[$deposit->status] ?? 'gray' }}">{{ $deposit->status }}</span>
                </td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('savings.recurring_deposits.show', $deposit) }}" class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="ph ph-eye"></i>
                        </a>
                    </div>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10">
                    <x-empty icon="ph-calendar-blank" title="No recurring deposits yet" subtitle='Click "Open Deposit" to add one.' />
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