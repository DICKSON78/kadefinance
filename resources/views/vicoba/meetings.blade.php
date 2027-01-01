@extends('layouts.app')

@section('title', 'Meetings - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Meetings" :subtitle="$chosen?->name ?? 'All groups'"><x-slot:actions>@include('vicoba._picker')@can('vicoba.decide')<button type="button" class="kade-btn kade-btn-outline no-print" onclick="openModal('tells')"><i class="ph ph-chat-text"></i> Messages to members</button>@endcan</x-slot:actions></x-page-head>

@if($groups->isEmpty()) @include('vicoba._none') @else
<x-stat-cards :cards="$cards" />
<section class="card mb-4 no-print" x-data="keptMeetings({{ (int) \App\Support\Tenant::currentId() }})" x-show="rows.length" x-cloak><div class="card-header"><h2 class="font-semibold">On this device</h2><a :href="page" class="kade-btn kade-btn-primary kade-btn-sm">Open</a></div>
    <template x-for="row in rows" :key="row.group"><p class="flex flex-wrap justify-between gap-2 px-5 py-3 text-sm border-t border-gray-100"><b class="font-medium" x-text="row.name"></b><span class="text-gray-600" x-text="say(row)"></span></p></template></section>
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

@can('vicoba.decide')<x-modal id="tells" icon="ph-chat-text" title="Messages to members" subtitle="Each one costs SMS credit"><form method="POST" action="{{ route('vicoba.notices') }}" class="space-y-4">@csrf @method('PUT')
    <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="vicoba_receipts" value="1" class="mt-1" @checked($tells['vicoba_receipts'])><span><b class="font-medium">After a meeting</b><span class="block text-gray-600">What was written for the member, so that a wrong figure is seen the same day.</span></span></label>
    <label class="flex items-start gap-3 text-sm"><input type="checkbox" name="vicoba_reminders" value="1" class="mt-1" @checked($tells['vicoba_reminders'])><span><b class="font-medium">The day before a meeting</b><span class="block text-gray-600">The place, the time and what is due on a loan.</span></span></label>
    @include('vicoba._foot', ['id' => 'tells', 'label' => 'Save'])</form></x-modal>@endcan
@foreach($next->take(6) as $row)
    <x-modal :id="'remind'.$row['group']->id" icon="ph-chat-text" title="Remind the members" :subtitle="$row['group']->name"><form method="POST" action="{{ route('vicoba.remind', $row['group']) }}" class="space-y-4">@csrf
        <x-field label="Message" name="message" required hint="{name}, {group}, {date}, {time}, {place} and {debt} are filled in for each member. Every message costs SMS credit."><x-form.textarea name="message" rows="4" maxlength="400" required>Habari {name}, mkutano wa {group} ni tarehe {date} {{ $row['group']->config['meeting_time'] ? 'saa {time}' : '' }} {{ $row['group']->config['meeting_place'] ? '{place}' : '' }}. Deni lako ni {debt}. Karibu.</x-form.textarea></x-field>
        @include('vicoba._foot', ['id' => 'remind'.$row['group']->id, 'label' => 'Send to all members'])</form></x-modal>
@endforeach
@endif
@endsection
