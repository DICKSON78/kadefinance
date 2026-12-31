@extends('layouts.app')
@section('title', (isset($editing) ? 'Edit' : 'Add') . ' Savings Product - FedhaDesk')
@section('content')
<x-page-head icon="ph-package" title="{{ isset($editing) ? 'Edit Product' : 'Add Savings Product' }}" subtitle="{{ $product->name ?? 'New product' }}">
    <x-slot:actions>
        <a href="{{ route('savings.products') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </x-slot:actions>
</x-page-head>

@php
    $steps = old('steps', $product->exists ? $product->rateSteps->map->only(['from_days', 'from_amount', 'rate'])->values()->all() : []);
@endphp
<form x-data="{ type: @js(old('type', $product->type ?? 'savings')), steps: @js(array_values($steps)) }" method="POST" action="{{ isset($editing) ? route('savings.products.update', $product) : route('savings.products.store') }}">
    @csrf
    @if(isset($editing)) @method('PUT') @endif
    <x-steps save="Save product" :drafts="! isset($editing)" :filled="isset($editing)">
        <x-section icon="ph-info" title="Basic Information" subtitle="Name, type and interest terms of the product">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div class="md:col-span-2">
                    <x-field label="Product Name" name="name" required>
                        <x-form.input type="text" name="name" value="{{ old('name', $product->name) }}" required />
                    </x-field>
                </div>
                <x-field label="Code" name="code">
                    <x-form.input type="text" name="code" value="{{ old('code', $product->code) }}" placeholder="SP-001" />
                </x-field>
                <x-field label="Product Type" name="type" required>
                    <x-form.select name="type" x-model="type" required :disabled="isset($editing)">
                        <option value="savings" {{ old('type', $product->type ?? 'savings') === 'savings' ? 'selected' : '' }}>Regular Savings</option>
                        <option value="fixed_deposit" {{ old('type', $product->type ?? '') === 'fixed_deposit' ? 'selected' : '' }}>Fixed Deposit</option>
                        <option value="recurring_deposit" {{ old('type', $product->type ?? '') === 'recurring_deposit' ? 'selected' : '' }}>Recurring Deposit</option>
                    </x-form.select>
                </x-field>
                <x-field label="Interest Rate (%)" name="interest_rate" required>
                    <x-form.input type="number" name="interest_rate" value="{{ old('interest_rate', $product->interest_rate === null ? '' : (float) $product->interest_rate) }}" step="0.01" required />
                </x-field>
                @isset($editing)<input type="hidden" name="type" value="{{ $product->type }}">
                @if($product->type === 'savings')<x-field label="New rates begin on" name="rate_from" hint="Savers are told. A rate that is worse for them needs {{ \App\Services\SavingsService::NOTICE_DAYS }} days of notice" :error="$errors->first('rate_from')"><x-form.input type="date" id="rate_from" name="rate_from" min="{{ today()->toDateString() }}" value="{{ old('rate_from', today()->toDateString()) }}" /></x-field>@endif @endisset
                <x-field label="Interest Frequency" name="interest_frequency">
                    <x-form.select name="interest_frequency">
                        <option value="monthly" {{ old('interest_frequency', $product->interest_frequency ?? 'monthly') === 'monthly' ? 'selected' : '' }}>Monthly</option>
                        <option value="daily" {{ old('interest_frequency', $product->interest_frequency ?? '') === 'daily' ? 'selected' : '' }}>Daily</option>
                        <option value="annually" {{ old('interest_frequency', $product->interest_frequency ?? '') === 'annually' ? 'selected' : '' }}>Annually</option>
                    </x-form.select>
                </x-field>
                <x-field label="Interest Posting" name="interest_posting_frequency">
                    <x-form.select name="interest_posting_frequency">
                        <option value="monthly" {{ old('interest_posting_frequency', $product->interest_posting_frequency ?? 'monthly') === 'monthly' ? 'selected' : '' }}>Monthly</option>
                        <option value="quarterly" {{ old('interest_posting_frequency', $product->interest_posting_frequency ?? '') === 'quarterly' ? 'selected' : '' }}>Quarterly</option>
                        <option value="annually" {{ old('interest_posting_frequency', $product->interest_posting_frequency ?? '') === 'annually' ? 'selected' : '' }}>Annually</option>
                    </x-form.select>
                </x-field>
                <x-field label="Days per Year" name="days_in_year">
                    <x-form.input type="number" name="days_in_year" value="{{ old('days_in_year', $product->days_in_year ?? 365) }}" />
                </x-field>
            </div>
        </x-section>


            <x-section icon="ph-sliders-horizontal" title="Limits" subtitle="Deposit, withdrawal and activation limits">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <x-field label="Minimum Deposit (TZS)" name="min_deposit">
                        <x-form.input type="number" name="min_deposit" value="{{ old('min_deposit', $product->min_deposit ?? 0) }}" />
                    </x-field>
                    <x-field label="Minimum Balance (TZS)" name="min_balance">
                        <x-form.input type="number" name="min_balance" value="{{ old('min_balance', $product->min_balance ?? 0) }}" />
                    </x-field>
                    <x-field label="Minimum Balance for Interest (TZS)" name="min_balance_for_interest">
                        <x-form.input type="number" name="min_balance_for_interest" value="{{ old('min_balance_for_interest', $product->min_balance_for_interest ?? 0) }}" />
                    </x-field>
                    <x-field label="Lock-in Period (Days)" name="lock_in_period_days">
                        <x-form.input type="number" name="lock_in_period_days" value="{{ old('lock_in_period_days', $product->lock_in_period_days ?? 0) }}" />
                    </x-field>
                    <x-field label="Minimum Withdrawal (TZS)" name="min_withdrawal">
                        <x-form.input type="number" name="min_withdrawal" value="{{ old('min_withdrawal', $product->min_withdrawal ?? 0) }}" />
                    </x-field>
                    <x-field label="Maximum Withdrawal per Day (TZS)" name="max_withdrawal_per_day">
                        <x-form.input type="number" name="max_withdrawal_per_day" value="{{ old('max_withdrawal_per_day', $product->max_withdrawal_per_day ?? 0) }}" />
                    </x-field>
                    <x-field label="Withdrawal Limit per Day" name="withdrawal_limit_count">
                        <x-form.input type="number" name="withdrawal_limit_count" value="{{ old('withdrawal_limit_count', $product->withdrawal_limit_count ?? 0) }}" min="0" />
                    </x-field>
                    <div class="md:col-span-2 mt-1">
                        <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer">
                            <input type="hidden" name="is_active" value="0">
                            <input type="checkbox" name="is_active" value="1" class="rounded" style="accent-color:#4E5186" {{ old('is_active', $product->is_active ?? true) ? 'checked' : '' }}>
                            Active product
                        </label>
                    </div>
                </div>
            </x-section>
            @include('savings.products._rules')
    </x-steps>
</form>
@endsection