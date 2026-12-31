@extends('layouts.app')
@section('title', 'Loan Products - FedhaDesk')
@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head title="Loan Products" subtitle="Rates and terms of the loans you offer">
    <x-slot:actions>
        @can('loans.products')
        <a href="{{ route('loans.products.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Product
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

<x-list-tools :rows="$products" />
@if($products->isEmpty())
    <x-data-card title="Loan Products">
        <x-empty icon="ph-package" title="No loan products yet" subtitle="Add a product to start taking applications." />
    </x-data-card>
@else
    <div class="product-grid">
        @foreach($products as $product)
            <x-product-card
                :name="$product->name" :href="route('loans.products.show', $product)" :code="$product->code" icon="ph-money-wavy" :color="$product->interest_method === 'flat' ? '#6E72A8' : '#C2542D'" :active="$product->is_active"
                :rate="(float) $product->interest_rate.'%'"
                :rate-note="(\App\Models\LoanProduct::RATE_PERIODS[$product->rate_frequency] ?? 'per month').', '.($product->interest_method === 'flat' ? 'flat' : 'declining balance')"
                :terms="[
                    'Smallest loan' => 'TZS '.number_format($product->min_amount),
                    'Largest loan' => 'TZS '.number_format($product->max_amount),
                    'Term' => $product->min_duration.' to '.$product->max_duration.' '.$product->duration_unit,
                    'Processing fee' => (float) $product->processing_fee_pct > 0 ? (float) $product->processing_fee_pct.'%' : 'None',
                ]"
                :usage="$product->loans_count.' '.Str::plural('loan', $product->loans_count)">
                @can('loans.products')
                    <x-slot:actions>
                        <a href="{{ route('loans.products.edit', $product) }}" class="product-action"><i class="ph ph-pencil-simple"></i> Edit</a>
                        <form action="{{ route('loans.products.destroy', $product) }}" method="POST" data-confirm="Delete this product?">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="product-action is-danger" aria-label="Delete {{ $product->name }}" title="Delete"><i class="ph ph-trash"></i></button>
                        </form>
                    </x-slot:actions>
                @endcan
            </x-product-card>
        @endforeach
    </div>
    <div class="mt-4">{{ $products->links() }}</div>
@endif
@endsection
