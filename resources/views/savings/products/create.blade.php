@extends('layouts.app')
@section('title', (isset($editing) ? 'Edit' : 'Add') . ' Savings Product - KADEFinance')
@section('content')
<x-page-head icon="fa-box" title="{{ isset($editing) ? 'Edit Product' : 'Add Savings Product' }}" subtitle="{{ $product->name ?? 'New product' }}">
    <x-slot:actions>
        <a href="{{ route('savings.products') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i> Back
        </a>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar" style="background:#fef2f2; border-color:#fecaca;">
        <div class="flex items-start gap-3">
            <i class="fas fa-exclamation-triangle mt-0.5" style="color:#dc2626;"></i>
            <div>
                <p class="text-sm font-semibold" style="color:#b91c1c;">Please fix the following errors:</p>
                <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
                    @foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach
                </ul>
            </div>
        </div>
    </div>
@endif

<form method="POST" action="{{ isset($editing) ? route('savings.products.update', $product) : route('savings.products.store') }}">
    @csrf
    @if(isset($editing)) @method('PUT') @endif
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <x-section icon="fa-info-circle" title="Basic Information" subtitle="Name, type and interest terms of the product">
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
                    <x-form.select name="type" required>
                        <option value="savings" {{ old('type', $product->type ?? 'savings') === 'savings' ? 'selected' : '' }}>Regular Savings</option>
                        <option value="fixed_deposit" {{ old('type', $product->type ?? '') === 'fixed_deposit' ? 'selected' : '' }}>Fixed Deposit</option>
                        <option value="recurring_deposit" {{ old('type', $product->type ?? '') === 'recurring_deposit' ? 'selected' : '' }}>Recurring Deposit</option>
                    </x-form.select>
                </x-field>
                <x-field label="Interest Rate (%)" name="interest_rate" required>
                    <x-form.input type="number" name="interest_rate" value="{{ old('interest_rate', $product->interest_rate) }}" step="0.01" required />
                </x-field>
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

        <div class="space-y-6">
            <x-section icon="fa-sliders-h" title="Limits" subtitle="Deposit, withdrawal and activation limits">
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
                            <input type="checkbox" name="is_active" value="1" class="rounded" style="accent-color:#800020" {{ old('is_active', $product->is_active ?? true) ? 'checked' : '' }}>
                            Active product
                        </label>
                    </div>
                </div>
            </x-section>
            <button type="submit" class="kade-btn kade-btn-primary w-full justify-center py-3 text-base">
                <i class="fas fa-save"></i>
                <span>Save Product</span>
            </button>
        </div>
    </div>
</form>
@endsection