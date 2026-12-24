@extends('layouts.app')

@section('title', 'Savings - KADEFinance')

@section('content')
@php
    use App\Support\Money;
    $months = $trends->pluck('month');
@endphp
<x-dashboard title="Savings">
    <x-slot:actions>
        @can('savings.transact')
            <a href="{{ route('savings.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Open account</a>
        @endcan
    </x-slot:actions>

    <x-slot:figures>
        <x-stat-card icon="ph-piggy-bank" label="Savings held" :value="Money::short($stats['total_balance'])" hint2="In active accounts" :href="route('savings.index')" />
        <x-stat-card icon="ph-identification-card" label="Accounts" :value="number_format($stats['total_accounts'])" hint2="Active" :href="route('savings.index')" />
        <x-stat-card icon="ph-arrow-down" label="Deposits" :value="Money::short($trends->last()->deposits)" hint2="This month" />
        <x-stat-card icon="ph-arrow-up" label="Withdrawals" :value="Money::short($trends->last()->withdrawals)" hint2="This month" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Money deposited" :total="Money::short($trends->sum('deposits'))" :labels="$months" :values="$trends->pluck('deposits')" />
        <x-chart-card title="Money withdrawn" :total="Money::short($trends->sum('withdrawals'))" type="line" color="#F69872" :labels="$months" :values="$trends->pluck('withdrawals')" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Average balance" :value="Money::short($stats['avg_balance'])" caption="Per active account" />
        <x-figure-card title="Interest paid" :value="Money::short($stats['interest_posted'])" caption="Posted to savers so far" />
        <x-start-card :items="[
            ['Open a savings account', route('savings.create'), 'savings.transact'],
            ['Post interest', route('savings.post_interest'), 'savings.interest'],
            ['See interest history', route('savings.interest_history'), 'savings.interest'],
            ['See fixed deposits', route('savings.fixed_deposits'), 'savings.view'],
        ]" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Recent transactions</h2><a href="{{ route('savings.index') }}" class="text-sm font-medium text-[#2F5D5B] hover:underline">View accounts</a></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Account</th>
                    <th>Client</th>
                    <th>Type</th>
                    <th class="text-right">Amount</th>
                </tr>
            </thead>
            <tbody>
                @forelse($recent as $t)
                <tr>
                    <td class="text-gray-500">{{ $t->created_at?->format('d/m/Y') }}</td>
                    <td>
                        @if($t->account)
                            <a href="{{ route('savings.show', $t->account) }}" class="font-semibold text-[#2F5D5B] hover:underline">{{ $t->account->account_no }}</a>
                        @endif
                    </td>
                    <td>
                        {{ $t->account?->client?->full_name ?? '—' }}
                    </td>
                    <td>
                        @php
                            $badge = ['Deposit' => 'green', 'Withdrawal' => 'red', 'Interest' => 'blue', 'Transfer_In' => 'amber', 'Transfer_Out' => 'amber'];
                        @endphp
                        <span class="badge badge-{{ $badge[$t->type] ?? 'gray' }}">{{ $t->type }}</span>
                    </td>
                    <td class="text-right tabular-nums font-semibold {{ $t->type === 'Deposit' || $t->type === 'Transfer_In' ? 'text-emerald-600' : 'text-red-600' }}">TZS {{ number_format($t->amount) }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="5">
                        <x-empty icon="ph-receipt" title="No recent transactions" subtitle="Transactions will appear here as they are recorded." />
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <x-slot:rail>
        <x-rail-figures title="Money held for savers" :rows="[
            ['ph-piggy-bank', '#2E7D5B', Money::short($stats['total_balance']), 'Savings accounts'],
            ['ph-lock-simple', '#5F6299', Money::short($termDeposits), 'Fixed and recurring deposits'],
        ]" />
        <x-rail-counts title="Accounts by product" :rows="$byProduct->map(fn ($row) => [$row->product?->name ?? 'No product', number_format($row->accounts), $row->product ? route('savings.products.show', $row->product) : null])">No active accounts yet.</x-rail-counts>
        <x-donut-card title="Locked in" :percent="$lockedRatio" :caption="$lockedRatio === null ? 'No money held yet' : 'of savers\' money is in term deposits'" />
    </x-slot:rail>
</x-dashboard>
@endsection
