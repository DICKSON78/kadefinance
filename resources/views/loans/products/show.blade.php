@extends('layouts.app')
@section('title', $product->name.' - FedhaDesk')
@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

@php
    $percent = fn ($value) => (float) $value > 0 ? (float) $value.'%' : 'None';
    $grace = fn ($count) => $count > 0 ? $count.' '.Str::plural('installment', (int) $count) : 'None';
@endphp
<x-page-head :title="e($product->name)" :subtitle="e($product->code.($product->description ? ' · '.$product->description : ''))">
    <x-slot:actions>
        <a href="{{ route('loans.products') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> All products</a>
        @can('loans.products')
            <a href="{{ route('loans.products.edit', $product) }}" class="kade-btn kade-btn-primary"><i class="ph ph-pencil-simple"></i> Edit</a>
        @endcan
    </x-slot:actions>
</x-page-head>

@unless($product->is_active)
    <div class="notice notice-warning">This product is inactive.</div>
@endunless

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-money-wavy" label="Loans" value="{{ number_format($product->loans_count) }}" />
    <x-stat-card icon="ph-check-circle" label="Active loans" value="{{ number_format($activeLoans) }}" />
    <x-stat-card icon="ph-money-wavy" label="Disbursed" value="TZS {{ number_format($product->loans_sum_disbursed_amount ?? 0) }}" />
    <x-stat-card icon="ph-wallet" label="Outstanding" value="TZS {{ number_format($outstanding) }}" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <x-terms title="Interest and repayment" :items="[
        'Rate' => $terms->rate_description,
        'Installments' => $terms->amortization_type === 'equal_principal' ? 'Equal principal' : 'Equal payments',
        'Paid' => $product->duration_unit === 'weeks' ? 'Weekly' : 'Monthly',
        'Principal grace' => $grace($terms->grace_period_principal),
        'Interest grace' => $grace($terms->grace_period_interest),
    ]" />
    <x-terms title="Amount and term" :items="[
        'Smallest loan' => 'TZS '.number_format($product->min_amount),
        'Largest loan' => 'TZS '.number_format($product->max_amount),
        'Term' => $product->min_duration.' to '.$product->max_duration.' '.$product->duration_unit,
        'Collateral' => $product->requires_collateral ? 'Required' : 'Not required',
        'Guarantors' => $product->requires_guarantors ?: 'Not required',
        'Largest installment' => $product->max_installment_share ? (float) $product->max_installment_share.'% of what the client keeps' : 'No limit',
    ]" />
    <x-terms title="Fees and penalty" :items="[
        'Processing fee' => $percent($product->processing_fee_pct),
        'Insurance fee' => $percent($product->insurance_pct),
        'Insurer' => $product->insurer?->name ?? 'Own cover',
        'Late penalty' => $terms->penalty_description,
    ]" />
</div>

@include('loans._table', ['loans' => $loans, 'title' => 'Loans on this product'])
@endsection
