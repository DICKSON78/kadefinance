@extends('layouts.app')

@section('title', 'SaaS Console')

@section('content')
@php use App\Support\Money; @endphp
<x-dashboard title="Platform">
    <x-slot:figures>
        <x-stat-card icon="ph-bank" label="Institutions" :value="number_format($institutions)" :hint2="number_format($activeInstitutions).' active'" :href="route('saas.institutions')" />
        <x-stat-card icon="ph-receipt" label="Monthly income" :value="Money::short($mrr)" :hint2="'From '.number_format($activeSubscriptions).' paid plans'" :href="route('saas.plans')" />
        <x-stat-card icon="ph-briefcase" label="Portfolio" :value="Money::short($outstanding)" hint2="Outstanding, all tenants" />
        <x-stat-card icon="ph-money-wavy" label="Collected" :value="Money::short($collected)" hint2="All tenants, all time" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Paid to the platform" :total="Money::short($billed->sum())" :labels="$billed->keys()" :values="$billed" />
        <x-chart-card title="New institutions" :total="number_format($signups->sum())" type="line" color="#F69872" :money="false" :labels="$signups->keys()" :values="$signups" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Trials ending" :value="number_format($trialsEndingSoon)" caption="In the next 30 days" />
        <x-figure-card title="Invoices due" :value="Money::short($invoicesOutstanding)" caption="Waiting for payment" />
        <x-start-card title="Go to" :items="[
            ['Tenants', route('saas.institutions')],
            ['Plans and pricing', route('saas.plans')],
            ['App catalogue', route('saas.apps')],
            ['Payments', route('saas.payments')],
        ]" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Largest institutions by loans</h2><a href="{{ route('saas.institutions') }}" class="text-sm font-medium text-[#4E5186] hover:underline">View all</a></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Institution</th>
                    <th>Code</th>
                    <th>Clients</th>
                    <th>Loans</th>
                    <th>Users</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($topInstitutions as $institution)
                    <tr>
                        <td class="font-medium">{{ $institution->name }}</td>
                        <td><span class="badge badge-blue">{{ $institution->code }}</span></td>
                        <td>{{ number_format($institution->client_count) }}</td>
                        <td>{{ number_format($institution->loan_count) }}</td>
                        <td>{{ number_format($institution->user_count) }}</td>
                        <td>
                            @if($institution->is_active)
                                <span class="badge badge-green">Active</span>
                            @else
                                <span class="badge badge-red">Inactive</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <a href="{{ route('saas.institution.show', $institution) }}" class="text-sm text-[#4E5186] hover:underline">View</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-gray-500 py-8">No institutions with loans yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        </div>
    </section>

    <x-slot:rail>
        <x-rail-figures title="People and lending" :rows="[
            ['ph-users-three', '#5F6299', number_format($clients), 'Clients'],
            ['ph-user-gear', '#4E5186', number_format($users), 'Staff users'],
            ['ph-money-wavy', '#C2552F', Money::short($loansDisbursed), 'Lent on '.number_format($loans).' loans'],
        ]" />
        <x-rail-counts title="Mobile payments" :rows="[
            ['All requests', number_format($mobilePayments), route('saas.payments')],
            ['In progress', number_format($mobilePaymentsProcessing), route('saas.payments')],
        ]" />
        <x-donut-card title="On a paid plan" :percent="$institutions ? (int) round($activeSubscriptions / $institutions * 100) : null" color="#6BA8D1" caption="of institutions" />
    </x-slot:rail>
</x-dashboard>
@endsection
