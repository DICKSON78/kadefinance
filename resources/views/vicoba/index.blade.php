@extends('layouts.app')

@section('title', 'VICOBA - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $active = $groups->where('cycle_status', 'Active');
    $members = $groups->sum('members_count');
@endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])

<x-dashboard title="VICOBA">
    <x-slot:actions>
        @if($groups->isNotEmpty())<a href="{{ route('vicoba.create') }}" class="kade-btn kade-btn-outline"><i class="ph ph-plus"></i> New group</a><a href="{{ $active->count() === 1 ? route('vicoba.meeting.create', $active->first()) : route('vicoba.meetings') }}" class="kade-btn kade-btn-primary"><i class="ph ph-calendar-plus"></i> Record a meeting</a>@else<a href="{{ route('vicoba.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Start a group</a>@endif
    </x-slot:actions>

    <x-slot:figures>
        <x-stat-card icon="ph-house-line" label="Groups" :value="number_format($groups->count())" :hint2="number_format($active->count()).' in an open cycle'" :href="route('vicoba.groups')" />
        <x-stat-card icon="ph-users-three" label="Members" :value="number_format($members)" hint2="Active in their group" :href="route('vicoba.members')" />
        <x-stat-card icon="ph-money-wavy" label="Loan fund" :value="Money::short($groups->sum('loan_fund'))" hint2="Ready to lend" :href="route('vicoba.box')" />
        <x-stat-card icon="ph-first-aid-kit" label="Social fund" :value="Money::short($groups->sum('social_fund'))" hint2="Held for hardship" :href="route('vicoba.social')" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Money in" :total="Money::short($moneyIn->sum())" :labels="$moneyIn->keys()" :values="$moneyIn" />
        <x-chart-card title="Money out" :total="Money::short($moneyOut->sum())" type="line" color="#F69872" :labels="$moneyOut->keys()" :values="$moneyOut" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Meetings" :value="number_format($meetingsThisMonth)" caption="Held this month" />
        <x-figure-card title="Owed by members" :value="Money::short($openBalance)" :caption="'On '.number_format($openLoans).' internal loans'" />
        <x-start-card :items="array_filter([
            ($first = $groups->first(fn ($one) => $one->members_count < 10)) ? ['Add members to '.$first->name, route('vicoba.members.add', $first)] : null,
            ['Record a loan request', route('vicoba.loans', ['show' => 'requests'])],
            ['See fines not paid', route('vicoba.fines')],
            ['Print the constitution', route('vicoba.papers')],
        ])" />
    </div>

    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Groups</h2></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table kade-table-dense">
                <thead>
                    <tr>
                        <th>Group</th>
                        <th class="text-right">Members</th>
                        <th class="text-right">Shares</th>
                        <th class="text-right">Loan fund</th>
                        <th class="text-right">Social fund</th>
                        <th>Meets</th>
                        <th>Cycle</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($groups as $group)
                        <tr>
                            <td><a href="{{ route('vicoba.show', $group) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $group->name }}</a> <span class="text-gray-500">{{ $group->code }}</span></td>
                            <td class="text-right tabular-nums">{{ number_format($group->members_count) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($group->shares_total) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($group->loan_fund) }}</td>
                            <td class="text-right tabular-nums">{{ number_format($group->social_fund) }}</td>
                            <td class="text-gray-500">{{ $group->config['meeting_day'] }}</td>
                            <td><span class="badge badge-{{ $group->cycle_status === 'Active' ? 'green' : 'amber' }}">{{ $group->cycle_status === 'Active' ? 'Cycle '.$group->cycle_number : 'Shared out' }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-8 text-gray-500">No groups yet. Start the first one, then add its members.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-slot:rail>
        <x-rail-figures title="Shares and lending" :rows="[
            ['ph-coins', '#4E5186', Money::short($groups->sum('shares_total')), 'Member shares'],
            ['ph-money-wavy', '#C2552F', Money::short($openBalance), 'Owed by members'],
        ]" />
        <x-rail-counts title="Council loans" :rows="collect(\App\Http\Controllers\CouncilLoanController::STATUSES)->map(fn ($label, $key) => [$label, number_format($readiness[$key] ?? 0), route('vicoba.council.index')])->values()" />
        <x-donut-card title="Internal loans at risk" :percent="$lateRatio" :caption="$lateRatio === null ? 'No internal loans are open' : 'of what members owe is on late loans'" />
    </x-slot:rail>
</x-dashboard>

@endsection
