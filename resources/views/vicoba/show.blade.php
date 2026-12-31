@extends('layouts.app')

@section('title', $group->name . ' - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $cf = $group->config;
    $open = $group->cycle_status === 'Active';
    $last = $group->meetings->first();
    $statuses = \App\Http\Controllers\CouncilLoanController::STATUSES;
@endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

<x-dashboard :title="$group->name" :subtitle="$group->code.', meets on '.$cf['meeting_day'].', a share is TZS '.number_format($cf['share_value']).'. Cycle '.$group->cycle_number.($open ? ' is open' : ' was shared out').'.'">
    <x-slot:actions>
        <a href="{{ route('vicoba.group.certificate', $group) }}" data-look="pdf" data-look-url="{{ route('vicoba.group.certificate', [$group, 'view' => 'pdf']) }}" data-look-name="Certificate of {{ $group->name }}" class="kade-btn kade-btn-outline"><i class="ph ph-seal-check"></i> Certificate</a>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button>
        @if($open)
            <a href="{{ route('vicoba.meeting.create', $group) }}" class="kade-btn kade-btn-primary"><i class="ph ph-calendar-dots"></i> Record meeting</a>
        @else
            <form method="POST" action="{{ route('vicoba.cycle.start', $group) }}">
                @csrf
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-play"></i> Start cycle {{ $group->cycle_number + 1 }}</button>
            </form>
        @endif
    </x-slot:actions>

    <x-slot:banner><x-hero class="!mb-0" :title="$group->name" over="VICOBA group" :status="$group->cycle_status === 'Active' ? 'Active' : 'Shared out'" :tone="$group->cycle_status === 'Active' ? 'green' : 'gray'" :facts="[['ph-hash', $group->code], ['ph-users', $group->vicobaMembers->where('is_active', true)->count().' members'], ['ph-calendar-blank', 'Cycle '.$group->cycle_number], ['ph-calendar-dots', 'Meets on '.($group->config['meeting_day'] ?? '')]]" /></x-slot:banner>

    <x-slot:figures>
        <x-stat-card icon="ph-money-wavy" label="Loan fund" :value="Money::short($group->loan_fund)" hint2="Ready to lend" :href="route('vicoba.fund', $group)" />
        <x-stat-card icon="ph-first-aid-kit" label="Social fund" :value="Money::short($group->social_fund)" hint2="Held for hardship" :href="route('vicoba.fund', $group)" />
        <x-stat-card icon="ph-coins" label="Member shares" :value="Money::short($group->members->sum('pivot.share_capital'))" hint2="Saved this cycle" :href="route('vicoba.shares', ['group' => $group->id])" />
        <x-stat-card icon="ph-file-text" label="Members owe" :value="Money::short($openBalance)" hint2="With interest" :href="route('vicoba.loans', ['group' => $group->id])" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <x-chart-card title="Shares bought" :total="Money::short($savedMonthly->sum())" :labels="$savedMonthly->keys()" :values="$savedMonthly" />
        <x-chart-card title="Internal loans repaid" :total="Money::short($repaidMonthly->sum())" type="line" color="#F69872" :labels="$repaidMonthly->keys()" :values="$repaidMonthly" />
    </div>

    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <x-figure-card title="Members" :value="number_format($group->members->where('pivot.is_active', true)->count())" :caption="'Active, of '.number_format($group->members->count()).' on the register'" />
        <x-figure-card title="Meetings" :value="number_format($group->meetings->count())" :caption="$last ? 'Last on '.$last->meeting_date->format('d M Y') : 'None held yet'" />
        <x-start-card title="Do next" :items="array_filter([
            $group->members->isEmpty() ? ['Add the members', route('vicoba.members.add', $group)] : null,
            $group->members->isNotEmpty() && $group->meetings->isEmpty() && (float) $group->loan_fund === 0.0 ? ['Enter starting balances of a group that already runs', route('vicoba.start', $group)] : null,
            ['See the fund ledger', route('vicoba.fund', $group)],
            ['Print the cycle report', route('vicoba.reports', $group)],
            $open ? ['See the share-out', route('vicoba.shareout', $group)] : null,
        ])" />
    </div>

    <section class="card">
        <div class="card-header">
            <h2 class="font-semibold">Members</h2>
            <div class="flex flex-wrap gap-2 no-print"><a href="{{ route('vicoba.leaders', ['group' => $group->id]) }}" class="kade-btn kade-btn-outline kade-btn-sm">Leaders</a><a href="{{ route('vicoba.members.add', $group) }}" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-user-plus"></i> Add members</a></div>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table kade-table-dense">
                <thead>
                    <tr>
                        <th data-mark="person">Name</th>
                        <th class="text-right">Shares</th>
                        <th class="text-right">Social fund</th>
                        <th class="text-right">Owes</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th><span class="sr-only">Papers</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($group->members as $m)
                    @php
                        $mb = $m->pivot;
                        $loanOut = $loanBalances->get($mb->id, 0);
                    @endphp
                    <tr>
                        <td class="font-medium">
                            <a href="{{ route('vicoba.passbook', $mb->id) }}" class="hover:underline">{{ $m->full_name }}</a>
                            <span class="block text-xs font-normal text-gray-500">{{ $mb->member_no }}</span>
                        </td>
                        <td class="text-right">{{ number_format($mb->share_capital) }}</td>
                        <td class="text-right">{{ number_format($mb->social_fund) }}</td>
                        <td class="text-right {{ $loanOut > 0 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ number_format($loanOut) }}</td>
                        <td>
                            <form method="POST" action="{{ route('vicoba.member.update', [$group->id, $mb->id]) }}" class="flex items-center gap-1">
                                @csrf @method('PATCH')
                                <x-form.select name="role" class="!py-0.5 !text-xs min-w-28" aria-label="Role of {{ $m->full_name }}" onchange="this.form.submit()">
                                    @foreach (['Member', ...\App\Models\VicobaTerm::ROLES] as $r)
                                        <option value="{{ $r }}" {{ $mb->role === $r ? 'selected' : '' }}>{{ $r }}</option>
                                    @endforeach
                                </x-form.select>
                            </form>
                        </td>
                        <td>
                            <span class="badge badge-{{ $mb->is_active ? 'green' : 'gray' }}">{{ $mb->is_active ? 'Active' : 'Left' }}</span>
                        </td>
                        <td class="text-right">
                            <div class="flex justify-end gap-2 text-xs">
                                <a href="{{ route('vicoba.passbook', $mb->id) }}" class="text-[#4E5186] hover:underline">Passbook</a>
                                <a href="{{ route('vicoba.certificate', $mb->id) }}" data-look="pdf" data-look-url="{{ route('vicoba.certificate', [$mb->id, 'view' => 'pdf']) }}" data-look-name="Share certificate of {{ $mb->name }}" class="text-gray-600 hover:underline">Certificate</a>
                                @if (! $mb->hasHistory())
                                <form method="POST" action="{{ route('vicoba.member.destroy', [$group->id, $mb->id]) }}" data-confirm="Remove this member?">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-red-600 hover:underline" aria-label="Remove member"><i class="ph ph-user-minus"></i></button>
                                </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="text-center py-8 text-gray-400">No members yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <x-slot:rail>
        <x-donut-card title="Council loan" :percent="(int) round($readiness['met'] / count($readiness['requirements']) * 100)" color="#6BA8D1" :caption="$statuses[$readiness['status']].': '.$readiness['met'].' of '.count($readiness['requirements']).' requirements met'">
            <a href="{{ route('vicoba.council.show', $group) }}" class="kade-btn kade-btn-outline w-full mt-4 no-print">{{ $readiness['status'] === 'ready' ? 'Open the report' : 'See what is left' }}</a>
        </x-donut-card>

        <section class="card p-4">
            <h2 class="font-semibold mb-3">Latest meetings</h2>
            <div class="space-y-2">
                @forelse ($group->meetings->take(6) as $m)
                    <div class="soft-row">
                        <span><a href="{{ route('vicoba.meetings.show', $m) }}" class="hover:underline">{{ $m->meeting_date->format('d M Y') }}</a><span class="block text-xs font-normal text-gray-500">{{ $m->meeting_no }}, {{ number_format($m->items_count) }} entries</span></span>
                        <span class="text-right">{{ number_format($m->cash_in - $m->cash_out) }}
                            @if ($m->status === 'Open')
                                <form method="POST" action="{{ route('vicoba.meeting.close', $m) }}" class="no-print">
                                    @csrf
                                    <button type="submit" class="block ml-auto text-xs font-normal text-amber-700 hover:underline">Close it</button>
                                </form>
                            @else
                                <span class="block text-xs font-normal text-gray-500">Closed</span>
                            @endif
                            @if ($loop->first && $open)
                                <button type="button" onclick="openModal('reverseMeeting')" class="block ml-auto text-xs font-normal text-red-700 hover:underline no-print">Reverse</button>
                            @endif
                        </span>
                    </div>
                @empty
                    <p class="text-sm text-gray-500">No meetings yet.</p>
                @endforelse
            </div>
        </section>

        <x-rail-counts title="Loans from us" :rows="$group->loans->map(fn ($loan) => [$loan->loan_no.($loan->isOverdue() ? ', late' : ''), Money::short($loan->outstandingBalance), route('loans.show', $loan)])">This group has not borrowed from the institution.</x-rail-counts>
    </x-slot:rail>
</x-dashboard>

@if ($last && $open)
    <x-modal id="reverseMeeting" icon="ph-arrow-counter-clockwise" title="Reverse meeting {{ $last->meeting_no }}" subtitle="Shares, loans, repayments and funds go back to what they were before it">
        <form method="POST" action="{{ route('vicoba.meeting.reverse', $last) }}" class="space-y-4">
            @csrf
            <div><label class="form-label" for="reversal_reason">Reason <span class="req">*</span></label><x-form.input id="reversal_reason" name="reversal_reason" required minlength="5" placeholder="e.g. Amounts typed for the wrong member" /></div>
            <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('reverseMeeting')" class="kade-btn kade-btn-outline">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">Reverse meeting</button></div>
        </form>
    </x-modal>
@endif
@endsection
