@extends('layouts.app')

@section('title', 'Insurance products - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Product;
    use App\Services\Insurance\Rating;
    use App\Support\Money;
    $colors = ['#4E5186', '#C2552F', '#A8660F', '#2A6F97'];
@endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Products" subtitle="What you sell, at what price and with which taxes">
    <x-slot:actions>@can('ins.setup')<a href="{{ route('ins.products.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New product</a>@endcan</x-slot:actions>
</x-page-head>

@if($products->isEmpty())
    <section class="card"><x-empty icon="ph-tag" title="No products yet" subtitle="Add the covers you sell. Take each rate and tax from your filed tariff." /></section>
@else
    <div class="grid sm:grid-cols-2 xl:grid-cols-3 gap-4">
        @foreach($products as $product)
            <x-product-card :name="$product->name" :code="$product->code.', '.$product->class" :icon="Product::CLASSES[$product->class] ?? 'ph-shield'" :color="$colors[$loop->index % 4]" :active="$product->is_active" :href="route('ins.products.show', $product)"
                :rate="Rating::percent($product->rate)" rateNote=" of sum insured" :usage="$product->in_force_count.' in force'"
                :terms="['Lowest premium' => Money::short($product->min_premium), 'Period' => $product->period_months.' months', 'Commission' => Rating::percent($product->commission_rate), 'Taxes' => 'VAT '.Rating::percent($product->vat_rate).', levy '.Rating::percent($product->levy_rate)]">
                <x-slot:actions>@can('ins.setup')<a href="{{ route('ins.products.edit', $product) }}" class="product-action" aria-label="Edit {{ $product->name }}"><i class="ph ph-pencil-simple"></i> Edit</a>@endcan</x-slot:actions>
            </x-product-card>
        @endforeach
    </div>
@endif
@endsection
