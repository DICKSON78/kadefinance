@extends('layouts.app')

@section('title', 'Members - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Members" :subtitle="$chosen?->name ?? 'All groups'">
    <x-slot:actions>
        @include('vicoba._picker')
        @if($chosen)<a href="{{ route('vicoba.members.add', $chosen) }}" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Add members</a>@endif
    </x-slot:actions>
</x-page-head>

@if($groups->isEmpty()) @include('vicoba._none') @else
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users-three" label="Active" :value="number_format($counts['active'])" :hint2="\App\Support\Money::share($counts['active'], $counts['active'] + $counts['left'], 'of all members')" />
    <x-stat-card icon="ph-gender-female" label="Women" :value="number_format($counts['women'])" :hint2="\App\Support\Money::share($counts['women'], $counts['active'], 'of active members')" />
    <x-stat-card icon="ph-coins" label="Shares held" :value="Money::short($counts['shares'])" hint2="Put in by members" />
    <x-stat-card icon="ph-sign-out" label="Left or inactive" :value="number_format($counts['left'])" hint2="They no longer take part" />
</div>
@unless($chosen)<p class="notice notice-info mb-4">Choose a group at the top to add members to it.</p>@endunless

<section class="card">
    <div class="card-header flex-wrap gap-3">
        <div class="kade-tabs">@foreach(['' => 'Active', 'left' => 'Left', 'all' => 'All'] as $key => $label)<a href="{{ route('vicoba.members', array_filter(['group' => request('group'), 'status' => $key])) }}" class="kade-tab {{ (string) request('status') === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
        <form method="GET" class="no-print">@foreach(['group', 'status'] as $key)@if(request($key))<input type="hidden" name="{{ $key }}" value="{{ request($key) }}">@endif @endforeach<x-form.input type="search" name="q" value="{{ request('q') }}" placeholder="Name, number or phone" aria-label="Search a member" /></form>
    </div>
    <x-list-tools :rows="$members" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Member</th>@unless($chosen)<th>Group</th>@endunless<th>Phone</th><th>Post</th><th class="text-right">Shares</th><th class="text-right">Social fund</th><th class="text-right">Owes</th><th></th></tr></thead>
        <tbody>
            @forelse($members as $member)
                <tr>
                    <td><x-person :of="$member" :href="route('vicoba.passbook', $member->id)" :sub="$member->member_no.($member->is_active ? '' : ', '.($member->left_at ? 'left '.$member->left_at->format('d M Y') : 'inactive'))" /></td>
                    @unless($chosen)<td><a href="{{ route('vicoba.show', $member->group) }}" class="hover:underline">{{ $member->group->name }}</a></td>@endunless
                    <td>{{ $member->client?->phone }}</td><td>{{ $member->role === 'Member' ? '' : $member->role }}</td>
                    <td class="text-right tabular-nums">{{ number_format($member->share_capital) }}</td><td class="text-right tabular-nums">{{ number_format($member->social_fund) }}</td>
                    <td class="text-right tabular-nums {{ $member->owed > 0 ? 'text-red-700 font-semibold' : '' }}">{{ number_format($member->owed) }}</td>
                    <td class="text-right"><div class="flex justify-end gap-1">
                        @can('clients.manage')<a href="{{ route('clients.edit', $member->client_id) }}" class="kade-icon-btn kade-icon-btn-brand" title="Edit details" aria-label="Edit details of {{ $member->name }}"><i class="ph ph-pencil-simple"></i></a>@endcan
                        <a href="{{ route('vicoba.certificate', $member->id) }}" data-look="pdf" data-look-url="{{ route('vicoba.certificate', [$member->id, 'view' => 'pdf']) }}" data-look-name="Share certificate of {{ $member->name }}" class="kade-icon-btn kade-icon-btn-brand" title="Share certificate" aria-label="Share certificate of {{ $member->name }}"><i class="ph ph-medal"></i></a>
                        @can('vicoba.decide')@if($member->is_active)<button type="button" class="kade-icon-btn kade-icon-btn-red" title="Leaves the group" aria-label="{{ $member->name }} leaves the group" onclick="openModal('leave{{ $member->id }}')"><i class="ph ph-sign-out"></i></button>@else<form method="POST" action="{{ route('vicoba.member.update', [$member->group_id, $member->id]) }}" class="inline">@csrf @method('PATCH')<input type="hidden" name="is_active" value="1"><button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Take back</button></form>@endif @endcan
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty icon="ph-users-three" title="No members here" subtitle="Add the members of the group; they can then buy shares at its meetings." /></td></tr>
            @endforelse
        </tbody>
    </table></div>
    @if($members->hasPages())<div class="px-5 py-4">{{ $members->links() }}</div>@endif
</section>

@foreach($members->where('is_active', true) as $member)
    <x-modal :id="'leave'.$member->id" icon="ph-sign-out" :title="$member->name.' leaves'" :subtitle="$member->group->name">
        <form method="POST" action="{{ route('vicoba.members.leave', $member->id) }}" class="space-y-4">@csrf
            <p class="text-sm">Holds shares of TZS {{ number_format($member->share_capital) }}@if($member->owed > 0) and owes TZS {{ number_format($member->owed) }} in loans. What is owed is taken from the shares first @endif. The rest is paid now, at what the shares are worth today and without profit.@if(($prices[$member->group_id] ?? 1) < 1) <b>After the loss of the group, TZS 100 of shares are worth TZS {{ number_format($prices[$member->group_id] * 100, 2) }}.</b>@endif</p>
            <div class="grid sm:grid-cols-2 gap-4">@include('vicoba._place', ['label' => 'Paid from'])</div>
            <x-field label="Why" name="reason" required><x-form.input name="reason" required minlength="3" maxlength="160" placeholder="e.g. Moves to another region" /></x-field>
            <div x-data="{ died: false }" class="space-y-4"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="died" value="1" x-model="died"> The member died</label>
                <div x-show="died" x-cloak class="space-y-4"><div class="grid sm:grid-cols-2 gap-4"><x-field label="Day of death" name="died_on"><x-form.input type="date" name="died_on" max="{{ today()->toDateString() }}" ::required="died" /></x-field><x-field label="Death certificate number" name="certificate"><x-form.input name="certificate" maxlength="60" ::required="died" /></x-field></div>
                <x-field label="Who received it for the family" name="paid_to" hint="Needed only when the heirs and their shares are not written on the page of the client."><x-form.input name="paid_to" maxlength="160" /></x-field></div></div>
            @include('vicoba._foot', ['id' => 'leave'.$member->id, 'label' => 'Pay and let go'])
        </form>
    </x-modal>
@endforeach
@endif
@endsection
