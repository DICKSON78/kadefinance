@extends('layouts.app')
@section('title', 'Savings Products - KADEFinance')
@section('content')

@include('partials.module-tabs', ['module' => 'savings'])

@php
    $typeLabels = ['savings' => 'Regular Savings', 'fixed_deposit' => 'Fixed Deposit', 'recurring_deposit' => 'Recurring Deposit'];
    $typeColors = ['savings' => '#800020', 'fixed_deposit' => '#e8b44c', 'recurring_deposit' => '#3b82f6'];
    $typeIcBg = ['savings' => 'rgba(128,0,32,0.08)', 'fixed_deposit' => 'rgba(232,180,76,0.15)', 'recurring_deposit' => 'rgba(59,130,246,0.1)'];
    $typeIcon = ['savings' => 'fa-piggy-bank', 'fixed_deposit' => 'fa-clock', 'recurring_deposit' => 'fa-calendar-alt'];
@endphp
<x-page-head icon="fa-box" title="Savings Products" subtitle="Products, rates and terms of savings accounts">
    <x-slot:actions>
        <a href="{{ route('savings.products.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i> Add Product
        </a>
    </x-slot:actions>
</x-page-head>

<x-data-card title="Savings Products" :count="$products->total()">
    <div class="p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @forelse($products as $product)
            <div class="card hover:shadow-lg transition-shadow" style="border-top: 3px solid {{ $typeColors[$product->type] ?? '#800020' }};">
                <div class="card-body">
                    <div class="flex items-start justify-between mb-3">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center" style="background: {{ $typeIcBg[$product->type] ?? 'rgba(128,0,32,0.08)' }};">
                            <i class="fas {{ $typeIcon[$product->type] ?? 'fa-piggy-bank' }}" style="color:{{ $typeColors[$product->type] ?? '#800020' }};"></i>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span class="badge badge-{{ $product->is_active ? 'green' : 'gray' }}">{{ $product->is_active ? 'Active' : 'Inactive' }}</span>
                            <span class="badge badge-{{ $product->type === 'fixed_deposit' ? 'amber' : ($product->type === 'recurring_deposit' ? 'blue' : 'brand') }}">{{ $typeLabels[$product->type] ?? $product->type }}</span>
                        </div>
                    </div>
                    <h3 class="font-bold text-gray-900 mb-1">{{ $product->name }}</h3>
                    <p class="text-xs text-gray-400 mb-4">{{ $product->code ?? '—' }} · {{ $product->accounts_count }} accounts</p>
                    <div class="grid grid-cols-2 gap-3 text-xs mb-4">
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Interest</p>
                            <p class="font-bold text-gray-900">{{ number_format($product->interest_rate, 2) }}% <span class="text-gray-400 font-normal">/ {{ $product->interest_frequency }}</span></p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Minimum Deposit</p>
                            <p class="font-bold text-gray-900">TZS {{ number_format($product->min_deposit) }}</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Minimum Balance</p>
                            <p class="font-bold text-gray-900">TZS {{ number_format($product->min_balance) }}</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Max Withdrawal/Day</p>
                            <p class="font-bold text-gray-900">TZS {{ number_format($product->max_withdrawal_per_day) }}</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Minimum Withdrawal</p>
                            <p class="font-bold text-gray-900">TZS {{ number_format($product->min_withdrawal) }}</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Lock-in Days</p>
                            <p class="font-bold text-gray-900">{{ $product->lock_in_period_days }} <span class="text-gray-400 font-normal">days</span></p>
                        </div>
                    </div>
                    <div class="flex gap-2 pt-3 border-t border-gray-100">
                        <a href="{{ route('savings.products.edit', $product) }}" class="kade-btn kade-btn-outline kade-btn-sm flex-1 justify-center">
                            <i class="fas fa-pen"></i> Edit
                        </a>
                    </div>
                </div>
            </div>
            @empty
            <div class="md:col-span-2 xl:col-span-3">
                <x-empty icon="fa-box" title="No savings products yet" subtitle="Click "Add Product" to create the first one." />
            </div>
            @endforelse
        </div>
    </div>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $products->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection