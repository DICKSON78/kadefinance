@extends('layouts.app')
@section('title', 'Loan Products - KADEFinance')
@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="fa-box" title="Loan Products" subtitle="Products and loan terms">
    <x-slot:actions>
        <a href="{{ route('loans.products.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i> Add Product
        </a>
    </x-slot:actions>
</x-page-head>

<x-data-card title="Loan Products" :count="$products->total()">
    <div class="p-6">
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
            @forelse($products as $product)
            <div class="card hover:shadow-lg transition-shadow" style="border-top: 3px solid {{ $product->interest_method === 'flat' ? '#e8b44c' : '#800020' }};">
                <div class="card-body">
                    <div class="flex items-start justify-between mb-3">
                        <div class="w-12 h-12 rounded-xl flex items-center justify-center" style="background: {{ $product->interest_method === 'flat' ? 'rgba(232,180,76,0.15)' : 'rgba(128,0,32,0.08)' }};">
                            <i class="fas fa-hand-holding-usd" style="color:{{ $product->interest_method === 'flat' ? '#d99a2b' : '#800020' }};"></i>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <span class="badge badge-{{ $product->is_active ? 'green' : 'gray' }}">{{ $product->is_active ? 'Active' : 'Inactive' }}</span>
                            <span class="badge {{ $product->interest_method === 'flat' ? 'badge-amber' : 'badge-brand' }}">{{ $product->interest_method }}</span>
                        </div>
                    </div>
                    <h3 class="font-bold text-gray-900 mb-1">{{ $product->name }}</h3>
                    <p class="text-xs text-gray-400 mb-1">{{ $product->code }} · {{ $product->loans_count }} loans</p>
                    <p class="text-sm text-gray-500 mb-4 line-clamp-2">{{ $product->description ?? $product->interest_rate . '% ' . $product->rate_frequency }}</p>
                    <div class="grid grid-cols-2 gap-3 text-xs mb-4">
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Interest</p>
                            <p class="font-bold text-gray-900">{{ number_format($product->interest_rate, 2) }}%</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Amount</p>
                            <p class="font-bold text-gray-900">TZS {{ number_format($product->min_amount) }} – {{ number_format($product->max_amount) }}</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Tenure</p>
                            <p class="font-bold text-gray-900">{{ $product->min_duration }}–{{ $product->max_duration }} {{ $product->duration_unit }}</p>
                        </div>
                        <div class="p-2 rounded-lg bg-gray-50">
                            <p class="text-gray-400">Fee</p>
                            <p class="font-bold text-gray-900">{{ number_format($product->processing_fee_pct, 2) }}%</p>
                        </div>
                    </div>
                    <div class="flex gap-2 pt-3 border-t border-gray-100">
                        <a href="{{ route('loans.products.edit', $product) }}" class="kade-btn kade-btn-outline kade-btn-sm flex-1 justify-center">
                            <i class="fas fa-pen"></i> Edit
                        </a>
                        <form action="{{ route('loans.products.destroy', $product) }}" method="POST" data-confirm="Delete this product?" class="flex-1">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="kade-btn kade-btn-outline kade-btn-sm w-full justify-center text-red-600">
                                <i class="fas fa-trash"></i> Delete
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            @empty
            <div class="md:col-span-2 xl:col-span-3">
                <x-empty icon="fa-box" title="No loan products yet" subtitle="Click "Add Product" to create the first one." />
            </div>
            @endforelse
        </div>
    </div>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $products->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection