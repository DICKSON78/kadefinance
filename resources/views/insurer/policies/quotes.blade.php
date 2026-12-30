@extends('layouts.app')

@section('title', 'Quotations - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Quotations" subtitle="Offers that are not policies yet">
    <x-slot:actions>@can('ins.underwrite')<a href="{{ route('ins.policies.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New quotation</a>@endcan</x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-file-text" label="Ready to issue" :value="number_format($counts['Quotation'] ?? 0)" :href="route('ins.quotes', ['status' => 'Quotation'])" hint2="Waiting for the customer" />
    <x-stat-card icon="ph-shield-warning" label="Waiting for a director" :value="number_format($counts['Referred'] ?? 0)" :href="route('ins.quotes', ['status' => 'Referred'])" hint2="Above the limit of an underwriter" />
    <x-stat-card icon="ph-check-circle" label="Approved" :value="number_format($counts['Approved'] ?? 0)" :href="route('ins.quotes', ['status' => 'Approved'])" hint2="Can be issued now" />
    <x-stat-card icon="ph-x-circle" label="Declined" :value="number_format($counts['Declined'] ?? 0)" :href="route('ins.quotes', ['status' => 'Declined'])" hint2="Not accepted" />
</div>
<section class="card">
    <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto_auto] gap-3 border-b border-gray-100">
        <x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Number, customer, phone or registration" aria-label="Search" />
        <x-form.select name="status" aria-label="Status">@foreach(['open' => 'All open', 'Quotation' => 'Ready to issue', 'Referred' => 'Waiting for a director', 'Approved' => 'Approved', 'Declined' => 'Declined'] as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach</x-form.select>
        <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Filter</button>
    </form>
    @include('insurer.policies._table', ['policies' => $quotes, 'money' => false])
</section>
@endsection
