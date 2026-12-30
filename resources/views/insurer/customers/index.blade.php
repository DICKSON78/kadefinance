@extends('layouts.app')

@section('title', 'Insurance customers - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Customers" subtitle="People and companies you insure">
    <x-slot:actions>@can('ins.underwrite')<a href="{{ route('ins.customers.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> New customer</a>@endcan</x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Customers" :value="number_format($counts->sum())" hint2="People and companies" />
    <x-stat-card icon="ph-user" label="People" :value="number_format($counts['Individual'] ?? 0)" :hint2="\App\Support\Money::share($counts['Individual'] ?? 0, $counts->sum(), 'of all customers')" />
    <x-stat-card icon="ph-buildings" label="Companies" :value="number_format($counts['Company'] ?? 0)" :hint2="\App\Support\Money::share($counts['Company'] ?? 0, $counts->sum(), 'of all customers')" />
    <x-stat-card icon="ph-shield-check" label="Covered today" :value="number_format($covered)" :hint2="\App\Support\Money::share($covered, $counts->sum(), 'of all customers')" />
</div>

<section class="card">
    <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto_auto] gap-3 border-b border-gray-100">
        <x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Name, number, phone or identity number" aria-label="Search" />
        <x-form.select name="kind" aria-label="Kind"><option value="">People and companies</option><option value="Individual" @selected(request('kind') === 'Individual')>People</option><option value="Company" @selected(request('kind') === 'Company')>Companies</option></x-form.select>
        <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Filter</button>
    </form>
    <x-list-tools :rows="$customers" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Customer</th><th>Kind</th><th>Phone</th><th>Where</th><th class="text-right">Policies in force</th><th></th></tr></thead>
            <tbody>
                @forelse($customers as $customer)
                    <tr>
                        <td><a href="{{ route('ins.customers.show', $customer) }}" class="font-medium hover:underline">{{ $customer->name }}</a><span class="block text-xs text-gray-600">{{ $customer->customer_no }}</span></td>
                        <td>{{ $customer->kind === 'Company' ? 'Company' : 'Person' }}</td>
                        <td>{{ $customer->phone }}</td>
                        <td>{{ $customer->district?->name ?? '—' }}<span class="block text-xs text-gray-600">{{ $customer->region?->name }}</span></td>
                        <td class="text-right tabular-nums">{{ $customer->in_force_count }}</td>
                        <td class="text-right"><a href="{{ route('ins.customers.show', $customer) }}" class="kade-btn kade-btn-outline kade-btn-xs">View</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-empty icon="ph-users-three" title="No customers here" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    @if($customers->hasPages())<div class="p-4">{{ $customers->links() }}</div>@endif
</section>
@endsection
