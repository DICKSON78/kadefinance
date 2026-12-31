@extends('layouts.app')

@section('title', $product->name.' - FedhaDesk')

@section('content')
@php
    use App\Services\Insurance\Rating;
    use App\Support\Money;
    $lines = fn (?string $text) => array_filter(array_map('trim', explode("\n", (string) $text)));
@endphp
<x-page-head :title="e($product->name)" :subtitle="$product->code.', '.$product->class.($product->is_active ? '' : ', not sold now')" :backUrl="route('ins.products.index')">
    <x-slot:actions><x-record-actions kind="ins-product" :record="$product" labels />@can('ins.setup')<a href="{{ route('ins.products.edit', $product) }}" class="kade-btn kade-btn-primary"><i class="ph ph-pencil-simple"></i> Edit</a>@endcan</x-slot:actions>
</x-page-head>
<x-hero :title="$product->name" icon="ph-shield-check" :over="$product->class" :status="$product->is_active ? 'Sold now' : 'Not sold now'" :tone="$product->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $product->code], ['ph-calendar-blank', $product->period_months.' months']]" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-percent" label="Rate" :value="Rating::percent($product->rate)" :hint2="'For '.$product->period_months.' months'" />
    <x-stat-card icon="ph-shield-check" label="In force" :value="number_format($inForce)" hint2="Policies today" />
    <x-stat-card icon="ph-money" label="Premium in force" :value="Money::short($premium)" hint2="On those policies" />
    <x-stat-card icon="ph-scales" label="Sum insured" :value="Money::short($sumInsured)" hint2="On those policies" />
</div>
<div class="grid lg:grid-cols-2 gap-4 mb-4">
    <x-terms title="Price and taxes" :items="['Lowest premium' => 'TZS '.number_format($product->min_premium), 'Commission' => Rating::percent($product->commission_rate), 'VAT' => Rating::percent($product->vat_rate), 'Insurance levy' => Rating::percent($product->levy_rate), 'Stamp duty' => 'TZS '.number_format($product->stamp_duty)]" />
    <x-terms title="Risk" :items="['Accepted by an underwriter up to' => $product->authority_limit === null ? 'No limit' : 'TZS '.number_format($product->authority_limit), 'Excess' => Rating::percent($product->excess_rate).' of the loss', 'Excess, at least' => 'TZS '.number_format($product->excess_min), 'Set aside for losses not reported' => Rating::percent($product->ibnr_rate).' of premium earned']" />
    @foreach(['What is covered' => [$product->covers, 'ph-check-circle'], 'What is not covered' => [$product->exclusions, 'ph-x-circle']] as $title => [$text, $icon])
        <section class="card p-5">
            <h2 class="font-semibold mb-3">{{ $title }}</h2>
            <ul class="space-y-2 text-sm">@forelse($lines($text) as $line)<li class="flex gap-2"><i class="ph {{ $icon }} mt-0.5 text-gray-500"></i><span>{{ $line }}</span></li>@empty<li class="text-gray-600">Not written yet.</li>@endforelse</ul>
        </section>
    @endforeach
</div>
<section class="card">
    <div class="card-header"><h2 class="font-semibold">Latest policies</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Policy</th><th>Customer</th><th>Ends</th><th class="text-right">Sum insured</th><th class="text-right">Premium</th><th>Status</th></tr></thead>
        <tbody>@forelse($policies as $policy)<tr><td><a href="{{ route('ins.policies.show', $policy) }}" class="font-medium hover:underline">{{ $policy->policy_no }}</a></td><td><x-person :of="$policy->customer" /></td><td>{{ $policy->ends_on->format('d M Y') }}</td><td class="text-right tabular-nums">{{ number_format($policy->sum_insured) }}</td><td class="text-right tabular-nums">{{ number_format($policy->premium) }}</td><td><span class="badge badge-{{ $policy->tone() }}">{{ $policy->stage() }}</span></td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-shield" title="No policies yet" /></td></tr>@endforelse</tbody>
    </table></div>
</section>
@endsection
