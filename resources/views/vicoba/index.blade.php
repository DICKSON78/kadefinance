@extends('layouts.app')

@section('title', 'VICOBA - KADEFinance')

@section('content')
@php
    use App\Support\Money;
    $active = $groups->where('cycle_status', 'Active');
    $members = $groups->sum('members_count');
@endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])

<x-dashboard title="VICOBA">
    <x-slot:actions>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('vicobaModal')"><i class="ph ph-plus"></i> New group</button>
    </x-slot:actions>

    <x-slot:figures>
        <x-stat-card icon="ph-house-line" label="Groups" :value="number_format($groups->count())" :hint2="number_format($active->count()).' in an open cycle'" />
        <x-stat-card icon="ph-users-three" label="Members" :value="number_format($members)" hint2="Active in their group" />
        <x-stat-card icon="ph-hand-coins" label="Loan fund" :value="Money::short($groups->sum('loan_fund'))" hint2="Ready to lend" />
        <x-stat-card icon="ph-first-aid-kit" label="Social fund" :value="Money::short($groups->sum('social_fund'))" hint2="Held for hardship" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Money in" :total="Money::short($moneyIn->sum())" :labels="$moneyIn->keys()" :values="$moneyIn" />
        <x-chart-card title="Money out" :total="Money::short($moneyOut->sum())" type="line" color="#F69872" :labels="$moneyOut->keys()" :values="$moneyOut" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Meetings" :value="number_format($meetingsThisMonth)" caption="Held this month" />
        <x-figure-card title="Owed by members" :value="Money::short($openBalance)" :caption="'On '.number_format($openLoans).' internal loans'" />
        <x-start-card :items="array_filter([
            ['Start a new group', '#vicobaModal'],
            ['Register a borrower', route('clients.create'), 'clients.manage'],
            ['Groups ready for a council loan', route('vicoba.council.index')],
            ($next = $active->first()) ? ['Record a meeting', route('vicoba.meeting.create', $next)] : null,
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
                            <td><a href="{{ route('vicoba.show', $group) }}" class="font-semibold text-[#2F5D5B] hover:underline">{{ $group->name }}</a> <span class="text-gray-500">{{ $group->code }}</span></td>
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
            ['ph-coins', '#2F5D5B', Money::short($groups->sum('shares_total')), 'Member shares'],
            ['ph-hand-coins', '#C2552F', Money::short($openBalance), 'Owed by members'],
        ]" />
        <x-rail-counts title="Council loans" :rows="collect(\App\Http\Controllers\CouncilLoanController::STATUSES)->map(fn ($label, $key) => [$label, number_format($readiness[$key] ?? 0), route('vicoba.council.index')])->values()" />
        <x-donut-card title="Internal loans at risk" :percent="$lateRatio" :caption="$lateRatio === null ? 'No internal loans are open' : 'of what members owe is on late loans'" />
    </x-slot:rail>
</x-dashboard>

<x-modal id="vicobaModal" icon="ph-house-line" title="Start a New VICOBA" subtitle="SACCOS / community bank setup" size="xl">
    <form method="POST" action="{{ route('vicoba.store') }}" class="space-y-4">
        @csrf
        <div>
            <label class="kade-label">Group Name</label>
            <x-form.input type="text" name="name" placeholder="e.g. Umoja VICOBA" required />
        </div>
        <div>
            <label class="kade-label">Description</label>
            <x-form.textarea name="description" rows="2" placeholder="Optional notes"></x-form.textarea>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="kade-label">Branch</label>
                <x-form.select name="branch_id">
                    <option value="">—</option>
                    @foreach (\App\Models\Branch::orderBy('name')->get() as $b)
                        <option value="{{ $b->id }}">{{ $b->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Center</label>
                <x-form.select name="center_id">
                    <option value="">—</option>
                    @foreach (\App\Models\Center::orderBy('name')->get() as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </x-form.select>
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div>
                <label class="kade-label">Share Value (TZS)</label>
                <x-form.input type="number" name="share_value" value="2000" min="100" required />
            </div>
            <div>
                <label class="kade-label">Social Fund (TZS/week)</label>
                <x-form.input type="number" name="social_fund_amount" value="1000" min="0" required />
            </div>
            <div>
                <label class="kade-label">Fine (TZS)</label>
                <x-form.input type="number" name="fine_amount" value="500" min="0" />
            </div>
        </div>
        <div class="grid grid-cols-3 gap-3">
            <div>
                <label class="kade-label">Max Loan = Shares ×</label>
                <x-form.input type="number" name="max_loan_multiple" value="3" min="1" step="0.5" />
            </div>
            <div>
                <label class="kade-label">Cycle Length (months)</label>
                <x-form.input type="number" name="cycle_months" value="12" min="1" />
            </div>
            <div>
                <label class="kade-label">Loan Term (weeks)</label>
                <x-form.input type="number" name="cycle_weeks" value="52" min="1" />
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
            <div>
                <label class="kade-label">Meeting Day</label>
                <x-form.select name="meeting_day">
                    @foreach (['Saturday', 'Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $d)
                        <option value="{{ $d }}" {{ $d === 'Saturday' ? 'selected' : '' }}>{{ $d }}</option>
                    @endforeach
                </x-form.select>
            </div>
        </div>
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Create VICOBA Group</button>
    </form>
</x-modal>
@endsection
