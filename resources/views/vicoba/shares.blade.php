@extends('layouts.app')

@section('title', 'Shares - FedhaDesk')

@section('content')
@php use App\Support\Money; $value = $chosen ? (float) $chosen->config['share_value'] : null; $now = $chosen ? $worth->get($chosen->id) : null; $people = $members->where('is_active', true)->sortBy('name')->values(); @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Shares" subtitle="Members buy shares at the meetings of the group">
    <x-slot:actions>@include('vicoba._picker')
        @can('vicoba.decide')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('give')"><i class="ph ph-arrows-left-right"></i> Give to a member</button>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('withdraw')"><i class="ph ph-hand-withdraw"></i> Pay shares back</button>@endcan</x-slot:actions>
</x-page-head>
@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-coins" label="Shares held" :value="Money::short($total)" :hint2="$value ? number_format($total / $value).' shares' : 'No price of a share yet'" />
    <x-stat-card icon="ph-users-three" label="Members with shares" :value="number_format($members->where('share_capital', '>', 0)->count())" :hint2="\App\Support\Money::share($members->where('share_capital', '>', 0)->count(), $members->count(), 'of members')" />
    @if($chosen)
        <x-stat-card icon="ph-tag" label="Price of a share" :value="number_format($value)" :hint2="$price < 1 ? 'Paid back at '.number_format($value * $price).' after a loss' : 'TZS, for this cycle'" />
        <x-stat-card icon="ph-chart-line-up" label="A share in cash today" :value="$now ? number_format($now) : '—'" hint2="If the cycle ended now" />
    @else
        <x-stat-card icon="ph-users-four" label="Groups" :value="number_format($groups->count())" hint2="In this institution" />
        <x-stat-card icon="ph-calendar-dots" label="Bought this month" :value="Money::short($months->last())" :hint2="today()->format('F Y')" />
    @endif
</div>
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <section class="card"><div class="card-header"><h2 class="font-semibold">Share register</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Member</th>@unless($chosen)<th>Group</th>@endunless<th class="text-right">Shares</th><th class="text-right">Worth (TZS)</th><th class="text-right">Part of the group</th><th></th></tr></thead>
        <tbody>@forelse($members as $member)
            @php $price = (float) $member->group->config['share_value']; $all = (float) $members->where('group_id', $member->group_id)->sum('share_capital'); @endphp
            <tr><td><x-person :of="$member" :href="route('vicoba.passbook', $member->id)" /></td>@unless($chosen)<td>{{ $member->group->name }}</td>@endunless
                <td class="text-right tabular-nums">{{ $price > 0 ? rtrim(rtrim(number_format($member->share_capital / $price, 1), '0'), '.') : '' }}</td><td class="text-right tabular-nums">{{ number_format($member->share_capital) }}</td><td class="text-right tabular-nums">{{ $all > 0 ? number_format($member->share_capital / $all * 100, 1) : 0 }}%</td>
                <td class="text-right"><a href="{{ route('vicoba.certificate', $member->id) }}" data-look="pdf" data-look-url="{{ route('vicoba.certificate', [$member->id, 'view' => 'pdf']) }}" data-look-name="Share certificate of {{ $member->name }}" class="kade-icon-btn kade-icon-btn-brand" title="Share certificate" aria-label="Share certificate of {{ $member->name }}"><i class="ph ph-medal"></i></a></td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-coins" title="No shares yet" /></td></tr>@endforelse</tbody>
    </table></div></section>
    <div class="space-y-4">
        <x-chart-card title="Shares bought" :total="Money::short($months->sum())" :labels="$months->keys()" :values="$months" />
        <section class="card p-5"><h2 class="font-semibold mb-3">Changes between meetings</h2><ul class="space-y-2 text-sm">
            @forelse($moves as $move)<li class="soft-row"><span class="min-w-0">{{ $move->member?->name }}<span class="block text-xs font-normal text-gray-500">{{ ['Withdrawn' => 'Paid back', 'Given' => 'Given to '.$move->receiver?->name, 'Used' => 'Used for debts'][$move->type] }}, {{ $move->moved_on->format('d M Y') }}</span></span><span class="text-right tabular-nums">{{ number_format($move->amount) }}@if($move->loss > 0)<span class="block text-xs font-normal text-red-700">Loss {{ number_format($move->loss) }}</span>@endif @can('vicoba.decide')@if($move->type === 'Given' || $move->ledger_id)<button type="button" class="block ml-auto text-xs font-normal text-red-700 hover:underline no-print" onclick="askReason('back', @js($move->type === 'Given' ? route('vicoba.shares.undo', $move) : route('vicoba.fund.undo', $move->ledger_id)), @js($move->member?->name.', TZS '.number_format($move->amount)))">Take back</button>@endif @endcan</span></li>
            @empty<li class="text-gray-500">Nothing yet.</li>@endforelse</ul></section>
    </div>
</div>
@can('vicoba.decide')<x-modal id="withdraw" icon="ph-hand-withdraw" title="Pay shares back" subtitle="At what they are worth today, never more than was paid for them"><form method="POST" action="{{ route('vicoba.shares.withdraw') }}" class="space-y-4">@csrf
    <x-field label="Member" name="member_id" required><x-form.select name="member_id" required>@include('vicoba._people')</x-form.select></x-field>
    <x-field label="Number of shares" name="shares" required><x-form.input type="number" min="1" name="shares" :value="old('shares')" required /></x-field>
    <div class="grid sm:grid-cols-2 gap-4">@include('vicoba._place', ['label' => 'Paid from'])</div>
    <x-field label="Why" name="reason" required><x-form.input name="reason" :value="old('reason')" required minlength="3" maxlength="160" /></x-field>
    @include('vicoba._foot', ['id' => 'withdraw', 'label' => 'Pay back'])</form></x-modal>
<x-modal id="give" icon="ph-arrows-left-right" title="Give shares to another member" subtitle="No money moves"><form method="POST" action="{{ route('vicoba.shares.give') }}" class="space-y-4">@csrf
    <x-field label="From" name="member_id" required><x-form.select name="member_id" required>@include('vicoba._people')</x-form.select></x-field>
    <x-field label="To" name="to_member_id" required><x-form.select name="to_member_id" required>@include('vicoba._people', ['field' => 'to_member_id'])</x-form.select></x-field>
    <x-field label="Number of shares" name="shares" required><x-form.input type="number" min="1" name="shares" :value="old('shares')" required /></x-field>
    <x-field label="Why" name="reason" required><x-form.input name="reason" :value="old('reason')" required minlength="3" maxlength="160" /></x-field>
    @include('vicoba._foot', ['id' => 'give', 'label' => 'Give the shares'])</form></x-modal>@endcan
@can('vicoba.decide')<x-reason-form id="back" title="Take this back" subtitle="The shares go back to who had them" label="Take back" />@endcan
@endif
@endsection
