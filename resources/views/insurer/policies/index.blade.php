@extends('layouts.app')

@section('title', 'Policies - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Policies" subtitle="Covers that were issued">
    <x-slot:actions>@can('ins.underwrite')<a href="{{ route('ins.policies.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New quotation</a>@endcan</x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-shield-check" label="In force" :value="number_format($inForce)" hint2="Covered today" />
    <x-stat-card icon="ph-scales" label="Sum insured" :value="Money::short($sumInsured)" hint2="On policies in force" />
    <x-stat-card icon="ph-money" label="Premium in force" :value="Money::short($premium)" :hint2="'About '.Money::short($inForce > 0 ? $premium / $inForce : 0).' each'" />
    <x-stat-card icon="ph-calendar-x" label="End within 60 days" :value="number_format($expiring)" :href="route('ins.renewals')" :hint2="\App\Support\Money::share($expiring, $inForce, 'of those in force')" />
</div>
<section class="card">
    <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto_auto_auto] gap-3 border-b border-gray-100">
        <x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Number, customer, phone or registration" aria-label="Search" />
        <x-form.select name="product" aria-label="Product"><option value="">All products</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(request()->integer('product') === $product->id)>{{ $product->name }}</option>@endforeach</x-form.select>
        <x-form.select name="status" aria-label="Status">@foreach(['In force', 'Not started', 'Expired', 'Cancelled', 'all'] as $value)<option value="{{ $value }}" @selected($status === $value)>{{ $value === 'all' ? 'All' : $value }}</option>@endforeach</x-form.select>
        <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Filter</button>
    </form>
    @include('insurer.policies._table', ['policies' => $policies, 'money' => true])
</section>
@endsection
