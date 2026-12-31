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
<x-hero :title="$product->name" icon="ph-package" over="Loan product" :status="$product->is_active ? 'Active' : 'Inactive'" :tone="$product->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $product->code], ['ph-percent', $terms->rate_description]]" />

@unless($product->is_active)
    <div class="notice notice-warning">This product is inactive.</div>
@endunless

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-money-wavy" label="Loans" value="{{ number_format($product->loans_count) }}" hint2="Applications and loans" />
    <x-stat-card icon="ph-check-circle" label="Active loans" value="{{ number_format($activeLoans) }}" :hint2="\App\Support\Money::share($activeLoans, $product->loans_count, 'of all')" />
    <x-stat-card icon="ph-money-wavy" label="Disbursed" value="TZS {{ number_format($product->loans_sum_disbursed_amount ?? 0) }}" hint2="Since the start" />
    <x-stat-card icon="ph-wallet" label="Outstanding" value="TZS {{ number_format($outstanding) }}" hint2="On active loans" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <x-terms title="Interest and repayment" :items="[
        'Rate' => $terms->rate_description,
        'Installments' => $terms->amortization_type === 'equal_principal' ? 'Equal principal' : 'Equal payments',
        'Paid' => \App\Support\LoanPeriods::name($product->duration_unit),
        'Principal grace' => $grace($terms->grace_period_principal),
        'Interest grace' => $grace($terms->grace_period_interest),
        'Days of interest' => \App\Models\LoanProduct::DAY_COUNTS[$product->day_count ?? 'periods'],
        'Rounded to' => $product->round_to ? 'TZS '.number_format($product->round_to) : 'Not rounded',
        'Down payment' => $percent($product->down_payment_pct),
        'Settled first' => \App\Models\LoanProduct::payOrders()[$product->pay_order] ?? 'Interest, fees, late charges, principal',
    ]" />
    <x-terms title="Amount and term" :items="[
        'Gives' => \App\Services\GoodsLoans::PRODUCT_GIVES[$product->gives ?? 'Any'],
        'Smallest loan' => 'TZS '.number_format($product->min_amount),
        'Largest loan' => 'TZS '.number_format($product->max_amount),
        'Term' => $product->min_duration.' to '.$product->max_duration.' '.$product->duration_unit,
        'Collateral' => $product->requires_collateral ? 'Required' : 'Not required',
        'Guarantors' => $product->requires_guarantors ?: 'Not required',
        'Collateral cover' => (float) $product->min_cover > 0 ? (float) $product->min_cover.'% of the principal' : 'Not checked',
        'Savings held' => (float) $product->guaranteed_pct > 0 || (float) $product->own_savings_pct > 0 ? max((float) $product->guaranteed_pct, (float) $product->own_savings_pct).'% of the loan, '.(float) $product->own_savings_pct.'% of it the borrower\'s' : 'None',
        'Between two loans' => $product->cooling_days ? $product->cooling_days.' days' : 'No wait',
        'Loan steps' => $product->cycle_limits ? collect($product->cycle_limits)->map(fn ($step) => number_format($step))->implode(', then ') : 'None',
        'Papers' => $product->papers === null ? 'As under Lending limits' : (collect($product->papers)->keys()->map(fn ($key) => \App\Services\LoanPapers::PAPERS[$key][0] ?? $key)->implode(', ') ?: 'None'),
        'Largest installment' => $product->max_installment_share ? (float) $product->max_installment_share.'% of what the client keeps' : 'No limit',
    ]" />
    <x-terms title="Fees and penalty" :items="[
        'Processing fee' => $percent($product->processing_fee_pct),
        'Insurance fee' => $percent($product->insurance_pct),
        'Insurer' => $product->insurer?->name ?? 'Own cover',
        'Late penalty' => $terms->penalty_description,
        'Before a late charge' => $product->penalty_grace_days ? $product->penalty_grace_days.' days' : 'No extra days',
        'Clearing early' => $percent($product->prepay_pct),
        'Deposit kept' => $percent($product->deposit_pct),
    ]" />
</div>

@include('loans._table', ['loans' => $loans, 'title' => 'Loans on this product'])
@endsection
