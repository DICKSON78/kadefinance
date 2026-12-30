@extends('layouts.app')
@section('title', 'Savings Products - FedhaDesk')
@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

@php
    $types = [
        'savings' => ['Regular savings', 'ph-piggy-bank', '#2F7F5E'],
        'fixed_deposit' => ['Fixed deposit', 'ph-lock-key', '#6E72A8'],
        'recurring_deposit' => ['Recurring deposit', 'ph-calendar-check', '#A9670F'],
    ];
    $money = fn ($amount, string $none) => (float) $amount > 0 ? 'TZS '.number_format($amount) : $none;
@endphp
<x-page-head title="Savings Products" subtitle="Rates and rules of the accounts you offer">
    <x-slot:actions>
        @can('savings.products')
        <a href="{{ route('savings.products.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Product
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<x-list-tools :rows="$products" />
@if($products->isEmpty())
    <x-data-card title="Savings Products">
        <x-empty icon="ph-package" title="No savings products yet" subtitle="Add a product to start opening accounts." />
    </x-data-card>
@else
    <div class="product-grid">
        @foreach($products as $product)
            @php([$type, $icon, $color] = $types[$product->type] ?? $types['savings'])
            <x-product-card
                :name="$product->name" :href="route('savings.products.show', $product)" :code="$type.($product->code ? ' · '.$product->code : '')" :icon="$icon" :color="$color" :active="$product->is_active"
                :rate="(float) $product->interest_rate.'%'" rate-note="interest a year"
                :terms="[
                    'Minimum deposit' => $money($product->min_deposit, 'None'),
                    'Minimum balance' => $money($product->min_balance, 'None'),
                    'Minimum withdrawal' => $money($product->min_withdrawal, 'None'),
                    'Withdrawal a day' => $money($product->max_withdrawal_per_day, 'No limit'),
                    'Lock-in' => $product->lock_in_period_days > 0 ? $product->lock_in_period_days.' days' : 'None',
                ]"
                :usage="$product->accounts_count.' '.Str::plural('account', $product->accounts_count)">
                @can('savings.products')
                    <x-slot:actions>
                        <a href="{{ route('savings.products.edit', $product) }}" class="product-action"><i class="ph ph-pencil-simple"></i> Edit</a>
                        <x-record-actions kind="savings-product" :record="$product" />
                    </x-slot:actions>
                @endcan
            </x-product-card>
        @endforeach
    </div>
    <div class="mt-4">{{ $products->links() }}</div>
@endif
@endsection
