@extends('layouts.app')

@section('title', 'Meetings - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Meetings" :subtitle="$chosen?->name ?? 'All groups'"><x-slot:actions>@include('vicoba._picker')</x-slot:actions></x-page-head>

@if($groups->isEmpty()) @include('vicoba._none') @else
<x-stat-cards :cards="$cards" />
@if($next->isNotEmpty())
<div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-4">
    @foreach($next->take(6) as $row)
        @php $cf = $row['group']->config; @endphp
        <section class="card p-4">
            <p class="text-sm text-gray-600">{{ $row['group']->name }}</p>
            <p class="font-semibold text-lg">{{ $row['day']->isToday() ? 'Today' : $row['day']->format('l, d M') }}{{ $cf['meeting_time'] ? ', '.$cf['meeting_time'] : '' }}</p>
            <p class="text-sm text-gray-500">{{ $cf['meeting_place'] ?: 'Place not written' }}</p>
            <div class="flex gap-2 mt-3 no-print"><a href="{{ route('vicoba.meeting.create', $row['group']) }}" class="kade-btn kade-btn-primary kade-btn-sm">Record</a><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('remind{{ $row['group']->id }}')"><i class="ph ph-chat-text"></i> Remind by SMS</button></div>
        </section>
    @endforeach
</div>
@endif

<section class="card"><div class="card-header"><h2 class="font-semibold">Held</h2></div><x-list-tools :rows="$meetings" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Date</th>@unless($chosen)<th>Group</th>@endunless<th>Came</th><th class="text-right">Shares</th><th class="text-right">Repaid</th><th class="text-right">Lent</th><th class="text-right">Social fund</th><th class="text-right">Fines</th><th>Cash count</th></tr></thead>
    <tbody>
        @forelse($meetings as $meeting)
            <tr><td><a href="{{ route('vicoba.meetings.show', $meeting) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $meeting->meeting_date->format('d M Y') }}</a><span class="block text-xs text-gray-500">{{ $meeting->meeting_no }}</span></td>
                @unless($chosen)<td>{{ $meeting->group->name }}</td>@endunless
                <td>{{ $meeting->listed ? $meeting->came.' of '.$meeting->listed : 'Not marked' }}</td>
                @foreach(['shares_collected', 'loan_repayments_collected', 'loans_disbursed', 'social_fund_collected', 'fines_collected'] as $key)<td class="text-right tabular-nums">{{ number_format($meeting->$key) }}</td>@endforeach
                <td>@if($meeting->cash_difference === null)<span class="text-gray-500">Not counted</span>@elseif($meeting->cash_difference == 0)<span class="badge badge-green">Agrees</span>@else<span class="badge badge-red">{{ $meeting->cash_difference > 0 ? 'Over' : 'Short' }} {{ number_format(abs($meeting->cash_difference)) }}</span>@endif</td></tr>
        @empty
            <tr><td colspan="9"><x-empty icon="ph-calendar-dots" title="No meetings yet" subtitle="Record the first one after adding the members." /></td></tr>
        @endforelse
    </tbody>
</table></div>@if($meetings->hasPages())<div class="px-5 py-4">{{ $meetings->links() }}</div>@endif</section>

@foreach($next->take(6) as $row)
    <x-modal :id="'remind'.$row['group']->id" icon="ph-chat-text" title="Remind the members" :subtitle="$row['group']->name"><form method="POST" action="{{ route('vicoba.remind', $row['group']) }}" class="space-y-4">@csrf
        <x-field label="Message" name="message" required hint="{name}, {group}, {date}, {time}, {place} and {debt} are filled in for each member. Every message costs SMS credit."><x-form.textarea name="message" rows="4" maxlength="400" required>Habari {name}, mkutano wa {group} ni tarehe {date} {{ $row['group']->config['meeting_time'] ? 'saa {time}' : '' }} {{ $row['group']->config['meeting_place'] ? '{place}' : '' }}. Deni lako ni {debt}. Karibu.</x-form.textarea></x-field>
        @include('vicoba._foot', ['id' => 'remind'.$row['group']->id, 'label' => 'Send to all members'])</form></x-modal>
@endforeach
@endif
@endsection
