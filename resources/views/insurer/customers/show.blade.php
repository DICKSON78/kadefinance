@extends('layouts.app')

@section('title', $customer->name.' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $issued = $customer->policies->whereNotNull('policy_no');
@endphp
<x-page-head :title="e($customer->name)" :subtitle="$customer->customer_no" :backUrl="route('ins.customers.index')">
    <x-slot:actions>
        @can('ins.underwrite')
            <a href="{{ route('ins.customers.edit', $customer) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Edit</a>
            <x-record-actions kind="ins-customer" :record="$customer" labels />
            <a href="{{ route('ins.policies.create', ['customer' => $customer->id]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New quotation</a>
        @endcan
    </x-slot:actions>
</x-page-head>
<x-hero :of="$customer" :title="$customer->name" :over="$customer->kind === 'Company' ? 'Company' : 'Customer'" :facts="[['ph-hash', $customer->customer_no], ['ph-phone', $customer->phone], ['ph-envelope-simple', $customer->email], ['ph-map-pin', implode(', ', array_filter([$customer->region?->name, $customer->district?->name]))]]" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-shield-check" label="Policies in force" :value="number_format($issued->filter(fn ($policy) => $policy->stage() === 'In force')->count())" :hint2="'Of '.$issued->count().' '.Str::plural('policy', $issued->count()).' issued'" />
    <x-stat-card icon="ph-money" label="Premium charged" :value="Money::short($issued->sum(fn ($policy) => $policy->transactions->sum('premium')))" hint2="On all policies" />
    <x-stat-card icon="ph-hourglass-medium" label="Owed" :value="Money::short($issued->sum(fn ($policy) => $policy->balance()))" hint2="Premium not paid yet" />
    <x-stat-card icon="ph-first-aid-kit" label="Claims" :value="number_format($claims->count())" :hint2="Money::short($claims->sum(fn ($claim) => $claim->total('Payment'))).' paid'" />
</div>

<div class="grid lg:grid-cols-3 gap-4 items-start">
    <div class="lg:col-span-2 space-y-4 min-w-0">
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Policies and quotations</h2></div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead><tr><th>Number</th><th>Cover</th><th class="text-right">Premium</th><th class="text-right">Owed</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($customer->policies as $policy)
                            <tr>
                                <td><a href="{{ route('ins.policies.show', $policy) }}" class="font-medium hover:underline">{{ $policy->number() }}</a><span class="block text-xs text-gray-600">{{ $policy->product->name }}</span></td>
                                <td>{{ $policy->starts_on->format('d M Y') }}<span class="block text-xs text-gray-600">to {{ $policy->ends_on->format('d M Y') }}</span></td>
                                <td class="text-right tabular-nums">{{ number_format($policy->premium) }}</td>
                                <td class="text-right tabular-nums">{{ $policy->isQuote() ? '—' : number_format($policy->balance()) }}</td>
                                <td><span class="badge badge-{{ $policy->tone() }}">{{ $policy->stage() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-empty icon="ph-shield" title="Nothing yet" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        @if($claims->isNotEmpty())
            <section class="card">
                <div class="card-header"><h2 class="font-semibold">Claims</h2></div>
                <div class="divide-y divide-gray-100">
                    @foreach($claims as $claim)
                        <a href="{{ route('ins.claims.show', $claim) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                            <span class="min-w-0"><span class="font-medium text-sm">{{ $claim->claim_no }}, {{ $claim->cause }}</span><span class="block text-xs text-gray-600">Lost on {{ $claim->loss_on->format('d M Y') }}, TZS {{ number_format($claim->approved_amount ?? $claim->estimate) }}</span></span>
                            <span class="badge badge-{{ $claim->tone() }}">{{ $claim->status }}</span>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif
        @include('partials.documents', ['kind' => 'insured', 'owner' => $customer, 'types' => \App\Models\Insurance\Customer::DOCUMENTS, 'canAdd' => Gate::allows('ins.underwrite'), 'canDelete' => Gate::allows('ins.underwrite')])
    </div>
    <x-terms title="Details" :items="array_filter([
        'Kind' => $customer->kind === 'Company' ? 'Company' : 'Person', 'Gender' => $customer->gender, 'Born' => $customer->date_of_birth?->format('d M Y'),
        'Contact person' => $customer->contact_person, 'Phone' => $customer->phone, 'Email' => $customer->email, $customer->id_type ?? 'Identity document' => $customer->id_no, 'TIN' => $customer->tin_no,
        'Work' => $customer->occupation, 'Lives in' => $customer->location, 'Address' => $customer->address, 'Branch' => $customer->branch?->name, 'Added' => $customer->created_at->format('d M Y'),
    ])" />
</div>
@endsection
