@extends('layouts.app')

@section('title', 'Loan insurance - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $uncovered = $openLoans - $coveredLoans;
@endphp
@include('partials.module-tabs', ['module' => 'insurance'])

<x-dashboard title="Loan insurance">
    <x-slot:figures>
        <x-stat-card icon="ph-receipt" label="Fees collected" :value="Money::short($fees)" hint2="All time, at payout" :href="route('insurance.loans')" />
        <x-stat-card icon="ph-calendar-check" label="This month" :value="Money::short($monthlyFees->last())" hint2="Fees collected" />
        <x-stat-card icon="ph-shield-check" label="Insured loans" :value="number_format($coveredLoans)" :hint2="'Of '.number_format($openLoans).' open loans'" :href="route('insurance.loans')" />
        <x-stat-card icon="ph-umbrella" label="Lent with cover" :value="Money::short($coveredValue)" hint2="On open loans" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Insurance fees" :total="Money::short($monthlyFees->sum())" :labels="$monthlyFees->keys()" :values="$monthlyFees" />
        <x-chart-card title="Loans paid out with cover" :total="Money::short($monthlyValue->sum())" type="line" color="#F69872" :labels="$monthlyValue->keys()" :values="$monthlyValue" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Without cover" :value="number_format($uncovered)" caption="Open loans with no insurance fee" :href="route('insurance.loans', ['cover' => 'none'])" />
        <x-figure-card title="Average fee" :value="$averageRate === null ? '—' : $averageRate.'%'" caption="Of the amount paid out" />
        <x-start-card title="Go to" :items="[
            ['Claims', route('insurance.claims')],
            ['Insurers and premiums', route('insurance.insurers'), 'insurance.manage'],
            ['See loans without cover', route('insurance.loans', ['cover' => 'none'])],
            ['Set the fee on a product', route('loans.products'), 'loans.products'],
            ['New loan application', route('loans.create'), 'loans.apply'],
        ]" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Latest insured loans</h2><a href="{{ route('insurance.loans') }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        @include('insurance._table', ['loans' => $recentLoans])
    </section>

    <x-slot:rail>
        <x-donut-card title="Open loans insured" :percent="$coverage" color="#6E72A8" :caption="$coverage === null ? 'No open loans yet' : number_format($coveredLoans).' of '.number_format($openLoans).' loans'" />
        <x-rail-counts title="Fees by product" :rows="$byProduct->map(fn ($row) => [$row->product?->name ?? 'No product', Money::short($row->fees), $row->product ? route('loans.products.show', $row->product) : null])">No insurance fees yet.</x-rail-counts>
        <x-rail-counts title="To do" :rows="[['Open claims', number_format($openClaims), route('insurance.claims')], ['Premiums owed to insurers', Money::short($premiumsOwed), Gate::allows('insurance.manage') ? route('insurance.insurers') : null], ['Products with no fee', number_format($productsWithout), Gate::allows('loans.products') ? route('loans.products') : null]]" />
    </x-slot:rail>
</x-dashboard>
@endsection
