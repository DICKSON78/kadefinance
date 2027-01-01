@extends('layouts.app')
@section('title', 'Online meetings - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'meet'])
@php $others = $staff->where('id', '!==', auth()->id()); @endphp
<x-page-head title="Online meetings" subtitle="Video meetings of your staff and of savings groups, at no cost. Nobody else can come in."><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('meetNow')"><i class="ph ph-video-camera"></i> Meet now</button><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newMeeting')"><i class="ph ph-calendar-plus"></i> Plan a meeting</button></x-slot:actions></x-page-head>

<x-stat-cards :cards="$cards" />
@foreach($live as $meeting)<section class="card p-5 mb-4 flex flex-wrap items-center gap-4 meet-live"><span class="section-icon"><i class="ph-fill ph-video-camera"></i></span><div class="min-w-0 flex-1"><p class="font-semibold truncate">{{ $meeting->title }}</p><p class="text-sm text-gray-600">Running since {{ $meeting->started_at->format('H:i') }}, held by {{ $meeting->host?->name ?? 'somebody who left' }}. {{ $meeting->people->filter->isInRoom()->count() }} inside.</p></div><a href="{{ route('meet.room', $meeting) }}" class="kade-btn kade-btn-primary"><i class="ph ph-sign-in"></i> Join</a></section>@endforeach

<div class="flex flex-wrap gap-2 mb-4">@foreach(['coming' => 'Coming', 'past' => 'Past'] as $key => $label)<a href="{{ route('meet.index', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$meetings" /><div class="overflow-x-auto"><table class="kade-table">
    <thead><tr><th data-mark="ph-video-camera">Meeting</th><th>When</th><th>Held by</th><th>{{ $show === 'past' ? 'Came' : 'Asked' }}</th><th>Status</th><th></th></tr></thead>
    <tbody>@forelse($meetings as $meeting)<tr>
        <td><a href="{{ route('meet.show', $meeting) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $meeting->title }}</a><span class="block text-xs text-gray-500">{{ $meeting->number }}{{ $meeting->group ? ', '.$meeting->group->name : '' }}</span></td>
        <td class="whitespace-nowrap">{{ $meeting->starts_at->format('D d M Y, H:i') }}</td><td><x-person :of="$meeting->host" :sub="$meeting->repeats ? \App\Models\OnlineMeeting::REPEATS[$meeting->repeats] : 'Once'" /></td>
        <td>{{ $show === 'past' ? $meeting->people->whereNotNull('joined_at')->count().' of '.$meeting->people->count() : $meeting->people->count() }}</td><td>@include('meetings._status')</td>
        <td class="text-right"><a href="{{ route('meet.show', $meeting) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-video-camera" :title="$show === 'past' ? 'No meeting was held yet' : 'No meeting is planned'" subtitle="Meetings you hold or are asked to show here." /></td></tr>@endforelse</tbody></table></div>@if($meetings->hasPages())<div class="px-5 py-4">{{ $meetings->links() }}</div>@endif</section>

<x-modal id="newMeeting" size="lg" icon="ph-calendar-plus" title="Plan a meeting" subtitle="Those you choose hear of it at once"><form method="POST" action="{{ route('meet.store') }}" class="space-y-4" x-data="{ group: @js((string) old('group_id', $openFor)), many: @js($groups->pluck('many', 'id')) }">@csrf
    @include('meetings._kind')
    @include('meetings._about') @include('meetings._people', ['people' => $others])
    @include('vicoba._foot', ['id' => 'newMeeting', 'label' => 'Plan it'])</form></x-modal>
<x-modal id="meetNow" icon="ph-video-camera" title="Meet now" subtitle="It starts at once"><form method="POST" action="{{ route('meet.store') }}" class="space-y-4">@csrf<input type="hidden" name="now" value="1"><input type="hidden" name="minutes_long" value="60">
    <x-field label="What is it about" name="now_title" required><x-form.input id="now_title" name="title" maxlength="150" value="Short meeting" required /></x-field>@include('meetings._people', ['people' => $others])
    @include('vicoba._foot', ['id' => 'meetNow', 'label' => 'Start'])</form></x-modal>
@php $first = $errors->any() && old('title') ? (old('now') ? 'meetNow' : 'newMeeting') : ($openFor && $groups->contains('id', $openFor) ? 'newMeeting' : null); @endphp
@if($first)<script>document.addEventListener('DOMContentLoaded', () => openModal(@js($first)));</script>@endif
@endsection
