@extends('layouts.app')
@section('title', $product->name.' - FedhaDesk')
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
        @if($planned && auth()->user()->can('savings.products'))<form method="POST" action="{{ route('savings.products.cancel_rate', $product) }}" data-confirm="The rate of {{ $product->interest_rate + 0 }}% goes on, and the savers are told. Take the new rate back?">@csrf<button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-counter-clockwise"></i> Cancel the new rate</button></form>@endif
    </x-slot:actions>
</x-page-head>
<x-hero :title="$product->name" icon="ph-piggy-bank" :over="$types[$product->type] ?? 'Savings'" :status="$product->is_active ? 'Active' : 'Inactive'" :tone="$product->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $product->code], ['ph-percent', (float) $product->interest_rate.'% a year']]" />

@unless($product->is_active)
    <div class="notice notice-warning">This product is inactive.</div>
@endunless

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-percent" label="Interest a year" value="{{ (float) $product->interest_rate }}%" hint2="Set on this product" />
    <x-stat-card icon="ph-users" :label="$deposits ? 'Deposits' : 'Accounts'" value="{{ number_format($deposits ? $deposits->total() : $product->accounts_count) }}" hint2="Since the start" />
    <x-stat-card icon="ph-check-circle" :label="$deposits ? 'Running' : 'Active accounts'" value="{{ number_format($deposits ? $running['count'] : $product->active_accounts_count) }}" :hint2="$deposits ? 'Not closed yet' : 'Open now'" />
    <x-stat-card icon="ph-wallet" label="Total balance" value="TZS {{ number_format($deposits ? $running['money'] : ($product->accounts_sum_balance ?? 0)) }}" :hint2="$deposits ? 'In running deposits' : 'In all accounts'" />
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

@if($product->type === 'savings')
    <div class="grid lg:grid-cols-2 gap-4 mb-4">
        <x-terms title="Below zero" :items="['Most an account may go' => $money($product->overdraft_max, 'Not allowed'), 'Interest on it' => (float) $product->overdraft_rate.'% a year']" />
        <x-terms title="Accounts nobody uses" :items="['Called dormant after' => $product->dormant_days ? number_format($product->dormant_days).' days' : number_format(\App\Models\SavingsAccount::DORMANT_DAYS).' days', 'Moved to unclaimed after' => $product->unclaimed_days ? number_format($product->unclaimed_days).' days' : 'Never']" />
        @if($product->is_compulsory)<x-terms title="Savings that come with a loan" :items="['Given back' => 'When the loan is paid', 'Kept in' => $product->keptIn?->name ?? 'No bank account chosen']" />@endif
        @if($past->count() > 1 || $planned)<x-terms title="Rates" :items="[...$past->mapWithKeys(fn ($rate) => [$rate->from_date->year === 2000 ? 'At first' : 'From '.$rate->from_date->format('d M Y') => (float) $rate->interest_rate.'% a year'])->all(), ...($planned ? ['Begins on '.$planned->from_date->format('d M Y') => (float) $planned->interest_rate.'% a year, '.$planned->told.' told'] : [])]" />@endif
    </div>
@else
    <div class="grid lg:grid-cols-2 gap-4 mb-4 items-start">
        <x-terms title="Time and early end" :items="[
            'Shortest' => $product->min_days ? number_format($product->min_days).' days' : 'No limit', 'Longest' => $product->max_days ? number_format($product->max_days).' days' : 'No limit',
            'Interest is added to the amount' => \App\Support\DepositInterest::COMPOUNDING[$product->compounding ?? 'none'],
            ...($product->type === 'recurring_deposit' ? ['Late contribution' => (float) $product->missed_fee > 0 ? 'TZS '.number_format($product->missed_fee).' after '.$product->grace_days.' days' : 'No fee'] : []),
            'Closed early' => ($product->early_rate === 'held' ? 'Rate of the days it was held' : 'Agreed rate').((float) $product->early_cut > 0 ? ', less '.(float) $product->early_cut.'%' : ''),
        ]" />
        @if($product->rateSteps->isNotEmpty())
            <section class="card"><div class="card-header"><h2 class="font-semibold">Interest by time and amount</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>From</th><th class="text-right">Amount from</th><th class="text-right">Interest a year</th></tr></thead>
                <tbody>@foreach($product->rateSteps as $step)<tr><td>{{ number_format($step->from_days) }} days</td><td class="text-right tabular-nums">{{ number_format($step->from_amount) }}</td><td class="text-right tabular-nums font-semibold">{{ $step->rate }}%</td></tr>@endforeach</tbody></table></div></section>
        @endif
    </div>
@endif

@if($deposits)
    <x-data-card :rows="$deposits" title="Deposits" :count="$deposits->total()">
        <table class="kade-table"><thead><tr><th>No.</th><th>Client</th><th class="text-right">Amount</th><th class="text-right">Interest a year</th><th>Last day</th><th>Status</th></tr></thead><tbody>
            @forelse($deposits as $deposit)<tr><td><a class="font-semibold text-[#4E5186] hover:underline" href="{{ route('savings.'.$product->type.'s.show', $deposit) }}">{{ $deposit->deposit_no }}</a></td><td><x-person :of="$deposit->client" /></td><td class="text-right tabular-nums font-semibold whitespace-nowrap">TZS {{ number_format($deposit->principal_amount ?? $deposit->balance) }}</td><td class="text-right tabular-nums">{{ (float) $deposit->interest_rate }}%</td><td>{{ $deposit->maturity_date?->format('d M Y') }}</td><td><span class="badge badge-{{ $statusTone[$deposit->status] ?? 'gray' }}">{{ $deposit->status }}</span></td></tr>
            @empty<tr><td colspan="6"><x-empty icon="ph-lock-simple" title="No deposits on this product yet" /></td></tr>@endforelse
        </tbody></table>
        <x-slot:footer><div class="px-6 py-4">{{ $deposits->links() }}</div></x-slot:footer>
    </x-data-card>
@else
<x-data-card :rows="$accounts" title="Accounts" :count="$accounts->total()">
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
                    <td class="font-semibold" style="color:#4E5186;">{{ $account->account_no }}</td>
                    <td><x-person :of="$account->client" /></td>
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
@endif
@endsection
