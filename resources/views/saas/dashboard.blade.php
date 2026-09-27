@extends('layouts.app')

@section('title', 'SaaS Console')

@section('content')
<div class="space-y-6">
    <x-page-head icon="fa-cloud" icon-tone="gold" title="SaaS Console" subtitle="Platform-wide monitoring across all tenant institutions" />

    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-4">
        <x-stat-card icon="fa-university" tone="brand" label="Institutions" :value="number_format($institutions)" :hint2="$activeInstitutions . ' active'" />
        <x-stat-card icon="fa-users" tone="blue" label="Clients" :value="number_format($clients)" :hint2="number_format($loans) . ' loans'" />
        <x-stat-card icon="fa-user-cog" tone="purple" label="Users" :value="number_format($users)" />
        <x-stat-card icon="fa-coins" tone="gold" label="Disbursed" :value="'TZS ' . number_format($loansDisbursed)" />
        <x-stat-card icon="fa-hand-holding-usd" tone="green" label="Collected" :value="'TZS ' . number_format($collected)" />
        <x-stat-card icon="fa-chart-pie" tone="red" label="Outstanding" :value="'TZS ' . number_format($outstanding)" />
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
        <x-stat-card icon="fa-receipt" tone="brand" label="Active Subs" :value="number_format($activeSubscriptions)" :hint2="'MRR TZS ' . number_format($mrr)" />
        <x-stat-card icon="fa-hourglass-half" tone="amber" label="Trials ending" :value="number_format($trialsEndingSoon)" :hint2="'next 30 days'" />
        <x-stat-card icon="fa-file-invoice-dollar" tone="red" label="Invoices due" :value="'TZS ' . number_format($invoicesOutstanding)" :hint2="'pending'" />
        <x-stat-card icon="fa-mobile-screen-button" tone="green" label="Mobile payments" :value="number_format($mobilePayments)" :hint2="number_format($mobilePaymentsProcessing) . ' processing · TZS ' . number_format($mobilePaymentsSuccess) . ' collected'" />
    </div>

    <x-data-card title="Top institutions by portfolio" :subtitle="'Approved and disbursing tenants — ' . $topInstitutions->count() . ' with loans'">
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
                                <span class="badge bg-green-100 text-green-800">Active</span>
                            @else
                                <span class="badge bg-red-100 text-red-800">Inactive</span>
                            @endif
                        </td>
                        <td class="text-right">
                            <a href="{{ route('saas.institution.show', $institution) }}" class="text-sm text-[#800020] hover:underline">View</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="text-center text-gray-500 py-8">No institutions with loans yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </x-data-card>
</div>
@endsection