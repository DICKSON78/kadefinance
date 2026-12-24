@extends('layouts.app')

@section('title', 'Loan Fund - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $sources = ['internal' => 'Own money', 'share_capital' => 'Share capital', 'bank' => 'Bank loan', 'donor' => 'Donor', 'other' => 'Other'];
    $active = $accounts->where('status', 'Active');
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Loan Fund" subtitle="The money set aside for lending">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('accountModal')"><i class="ph ph-plus"></i> New account</button>
        @if($active->isNotEmpty())
            <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('withdrawModal')"><i class="ph ph-arrow-up"></i> Take out</button>
            <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('depositModal')"><i class="ph ph-arrow-down"></i> Put in money</button>
        @endif
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-vault" label="Put in" :value="Money::short($stats['total_fund'])" :hint2="'Taken out '.Money::short($stats['total_withdrawals'])" />
    <x-stat-card icon="ph-hand-deposit" label="Lent out" :value="Money::short($stats['total_disbursed'])" hint2="All time" />
    <x-stat-card icon="ph-arrow-u-down-left" label="Principal paid back" :value="Money::short($stats['total_repaid'])" hint2="Can be lent again" />
    <x-stat-card icon="ph-wallet" label="Left to lend" :value="Money::short($stats['available'])" hint2="Put in, less taken out and lent, plus paid back" />
</div>

<div class="grid xl:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <section class="card min-w-0">
        <div class="card-header"><h2 class="font-semibold">Latest movements</h2><a href="{{ route('accounting.loan_fund.history') }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        @include('accounting._fund_table', ['transactions' => $recent])
    </section>
    <section class="card p-5">
        <h2 class="font-semibold mb-3">Accounts</h2>
        <div class="space-y-2">
            @forelse($accounts as $account)
                <div class="flex items-center gap-1.5">
                <a href="{{ route('accounting.loan_fund.history', ['account_id' => $account->id]) }}" class="soft-row flex-1 min-w-0">
                    <span class="min-w-0"><span class="block break-words">{{ $account->name }}</span><span class="block text-xs font-normal text-gray-600">{{ $sources[$account->source] ?? $account->source }}@if($account->status !== 'Active'), closed @endif</span></span>
                    <span class="tabular-nums whitespace-nowrap font-semibold">{{ number_format($account->balance) }}</span>
                </a>
                <x-record-actions kind="loan-fund-account" :record="$account" />
                </div>
            @empty
                <p class="text-sm text-gray-600">No account yet. Create one to put in money.</p>
            @endforelse
        </div>
    </section>
</div>

@foreach(['deposit' => ['Put in money', 'ph-arrow-down', 'Put in'], 'withdraw' => ['Take out money', 'ph-arrow-up', 'Take out']] as $action => [$title, $icon, $button])
    <x-modal id="{{ $action }}Modal" :icon="$icon" :title="$title">
        <form method="POST" action="{{ route('accounting.loan_fund.'.$action) }}" class="space-y-4">
            @csrf
            <div><label class="form-label" for="{{ $action }}_account">Account <span class="req">*</span></label>
                <x-form.select id="{{ $action }}_account" name="account_id" required>@foreach($active as $account)<option value="{{ $account->id }}">{{ $account->name }} ({{ number_format($account->balance) }})</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="{{ $action }}_amount">Amount (TZS) <span class="req">*</span></label><x-form.input type="number" id="{{ $action }}_amount" step="0.01" min="0.01" name="amount" required /></div>
            @if($action === 'deposit')
                <div><label class="form-label" for="deposit_source">Where it comes from <span class="req">*</span></label><x-form.select id="deposit_source" name="source" required>@foreach($sources as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></div>
                <div><label class="form-label" for="deposit_reference">Reference</label><x-form.input id="deposit_reference" name="reference" /></div>
            @else
                <div><label class="form-label" for="withdraw_description">What for</label><x-form.input id="withdraw_description" name="description" /></div>
            @endif
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('{{ $action }}Modal')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">{{ $button }}</button></div>
        </form>
    </x-modal>
@endforeach

<x-modal id="accountModal" icon="ph-wallet" title="New loan fund account">
    <form method="POST" action="{{ route('accounting.loan_fund.accounts.store') }}" class="space-y-4">
        @csrf
        <div><label class="form-label" for="account_name">Name <span class="req">*</span></label><x-form.input id="account_name" name="name" required placeholder="Main loan fund" /></div>
        <div><label class="form-label" for="account_source">Where the money comes from <span class="req">*</span></label><x-form.select id="account_source" name="source" required>@foreach($sources as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select></div>
        <div><label class="form-label" for="opening_balance">Opening balance (TZS)</label><x-form.input type="number" id="opening_balance" step="0.01" min="0" name="opening_balance" value="0" /></div>
        <div><label class="form-label" for="account_description">Description</label><x-form.textarea id="account_description" name="description" rows="2"></x-form.textarea></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('accountModal')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Create account</button></div>
    </form>
</x-modal>
@endsection
