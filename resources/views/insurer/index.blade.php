@extends('layouts.app')

@section('title', 'Insurance - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $ratio = fn ($value) => $value === null ? '—' : $value.'%';
@endphp
@include('partials.module-tabs', ['module' => 'ins'])

@if($institution && ! $institution->onboarding_complete)
    @can('ins.setup')
        <div class="notice notice-info no-print mb-4">
            <span class="flex-1 min-w-[220px]"><strong>Finish setting up your company.</strong> The licence number and TIN are printed on quotations, policies and receipts.</span>
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('company')">Add details</button>
        </div>
    @endcan
@endif

<x-dashboard title="Insurance" :subtitle="today()->format('l, d F Y')">
    <x-slot:actions>
        @can('ins.setup')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('company')"><i class="ph ph-buildings"></i> Company details</button>@endcan
        @can('ins.underwrite')<a href="{{ route('ins.policies.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New quotation</a>@endcan
    </x-slot:actions>
    <x-slot:figures>
        <x-stat-card icon="ph-shield-check" label="Policies in force" :value="number_format($inForce)" :hint2="Money::short($sumInsured).' insured'" :href="route('ins.policies.index')" />
        <x-stat-card icon="ph-money" label="Premium this year" :value="Money::short($year['written'])" :hint2="Money::short($year['earned']).' earned'" />
        <x-stat-card icon="ph-hourglass-medium" label="Premium owed" :value="Money::short($owed)" :hint2="$overdue > 0 ? Money::short($overdue).' is late' : 'Nothing late'" :href="route('ins.premium')" />
        <x-stat-card icon="ph-first-aid-kit" label="Open claims" :value="number_format($claims->count())" :hint2="Money::short($claims->sum(fn ($claim) => $claim->reserve())).' set aside'" :href="route('ins.claims.index')" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Premium written" :total="Money::short($written->sum())" :labels="$written->keys()" :values="$written" />
        <x-chart-card title="Claims paid" :total="Money::short($paid->sum())" type="line" color="#F69872" :labels="$paid->keys()" :values="$paid" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Claims that need the next step</h2></div>
        <div class="divide-y divide-gray-100">
            @forelse($claims->sortBy(fn ($claim) => $claim->nextStep()['due']?->timestamp ?? PHP_INT_MAX)->take(6) as $claim)
                @php $next = $claim->nextStep(); @endphp
                <a href="{{ route('ins.claims.show', $claim) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium text-sm">{{ $claim->claim_no }}, {{ $claim->policy->customer->name }}</span><span class="block text-xs text-gray-600">{{ $next['label'] }}, {{ strtolower($next['by']) }}</span></span>
                    @if($next['due'])<span class="badge {{ $claim->isLate() ? 'badge-red' : 'badge-blue' }}">{{ $claim->isLate() ? 'Late since' : 'By' }} {{ $next['due']->format('d M') }}</span>@endif
                </a>
            @empty
                <x-empty icon="ph-check-circle" title="No open claims" />
            @endforelse
        </div>
    </section>

    <x-slot:rail>
        <x-donut-card title="Loss ratio" :percent="$year['loss_ratio']" caption="Claims against premium earned this year">
            <dl class="mt-4 space-y-2 text-sm text-left">
                <div class="flex justify-between"><dt class="text-gray-600">Claims</dt><dd class="font-medium tabular-nums">{{ Money::short($year['incurred']) }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">After reinsurance</dt><dd class="font-medium tabular-nums">{{ $ratio($year['net_loss_ratio']) }}</dd></div>
            </dl>
        </x-donut-card>
        <x-rail-counts title="To do" :rows="[
            ['Quotations waiting for a director', $referred, route('ins.quotes', ['status' => 'Referred'])],
            ['Quotations still open', $quotes, route('ins.quotes')],
            ['Claims to decide', $toDecide, route('ins.claims.index')],
            ['Claims past the time allowed', $late->count(), route('ins.claims.index', ['status' => 'late'])],
            ['Policies to renew within 60 days', $renewals, route('ins.renewals')],
            ['Policies with late premium', $overdueCount, route('ins.premium')],
            ['Agent licences ending within 60 days', $licences, route('ins.intermediaries')],
        ]" />
        <x-start-card :items="[
            ['New customer', route('ins.customers.create'), 'ins.underwrite'],
            ['Report a claim', route('ins.claims.create'), 'ins.claims'],
            ['Receive premium', route('ins.premium'), 'ins.cash'],
            ['Close a month', route('ins.closings'), 'ins.books'],
        ]" />
    </x-slot:rail>
</x-dashboard>

@can('ins.setup')
    <x-modal id="company" icon="ph-buildings" title="Company details" subtitle="Printed on quotations, policies and receipts">
        <form method="POST" action="{{ route('ins.company') }}" class="space-y-4">
            @csrf @method('PUT')
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Insurance licence number" name="bot_license_no"><x-form.input id="bot_license_no" name="bot_license_no" :value="$institution?->bot_license_no" /></x-field>
                <x-field label="TIN" name="tin_no"><x-form.input id="tin_no" name="tin_no" :value="$institution?->tin_no" /></x-field>
                <x-field label="Phone" name="c_phone"><x-form.input type="tel" id="c_phone" name="phone" :value="$institution?->phone" /></x-field>
                <x-field label="Email" name="c_email"><x-form.input type="email" id="c_email" name="email" :value="$institution?->email" /></x-field>
                <div class="sm:col-span-2"><x-field label="Address" name="c_address"><x-form.input id="c_address" name="address" :value="$institution?->address" /></x-field></div>
            </div>
            @include('insurer._buttons', ['modal' => 'company', 'label' => 'Save details'])
        </form>
    </x-modal>
@endcan
@endsection
