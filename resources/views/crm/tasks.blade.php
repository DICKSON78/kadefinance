@extends('layouts.app')
@section('title', 'Tasks - FedhaDesk')
@section('content')
@php $keep = array_filter(['officer' => $officer]); @endphp
<x-page-head title="Tasks" subtitle="Calls, visits and everything else you promised"><x-slot:actions>@can('crm.manage')<form method="GET" class="w-44"><input type="hidden" name="show" value="{{ $show }}"><x-form.select name="officer" aria-label="Whose tasks"><option value="">Everybody</option>@foreach($officers as $one)<option value="{{ $one->id }}" @selected($officer === $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></form>@endcan <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newTask')"><i class="ph ph-plus"></i> New task</button></x-slot:actions></x-page-head>

<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['now' => 'Today and late ('.$counts['now'].')', 'next' => 'Coming ('.$counts['next'].')', 'calendar' => 'Calendar', 'done' => 'Done'] as $key => $label)<a href="{{ route('crm.tasks', ['show' => $key] + $keep) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
@if($show === 'calendar')
    @php $first = $month->startOfMonth()->startOfWeek(); $last = $month->endOfMonth()->endOfWeek(); $byDay = $tasks->groupBy(fn ($task) => $task->due_on->toDateString()); $leadsByDay = $leads->groupBy(fn ($lead) => $lead->follow_up_on->toDateString()); @endphp
    <section class="card p-4"><div class="flex justify-between items-center mb-3"><a class="kade-icon-btn" aria-label="Month before" href="{{ route('crm.tasks', ['show' => 'calendar', 'month' => $month->subMonth()->format('Y-m')] + $keep) }}"><i class="ph ph-caret-left"></i></a><h2 class="font-semibold">{{ $month->format('F Y') }}</h2><a class="kade-icon-btn" aria-label="Next month" href="{{ route('crm.tasks', ['show' => 'calendar', 'month' => $month->addMonth()->format('Y-m')] + $keep) }}"><i class="ph ph-caret-right"></i></a></div>
        <div class="overflow-x-auto"><div class="grid grid-cols-7 min-w-[720px] border-l border-t border-gray-200 text-sm">
            @foreach(['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $day)<div class="px-2 py-1.5 font-medium border-r border-b border-gray-200 bg-gray-50">{{ $day }}</div>@endforeach
            @for($day = $first; $day->lte($last); $day = $day->addDay())@php $key = $day->toDateString(); @endphp<div class="min-h-24 p-1.5 border-r border-b border-gray-200 min-w-0 {{ $day->month === $month->month ? '' : 'bg-gray-50 text-gray-500' }}"><span class="inline-flex items-center justify-center w-6 h-6 rounded-full text-xs {{ $day->isToday() ? 'bg-[#2F5D5B] text-white' : '' }}">{{ $day->day }}</span>
                @foreach($byDay->get($key, collect()) as $task)<a href="{{ $task->client ? route('crm.timeline', $task->client) : ($task->lead ? route('leads.show', $task->lead) : route('crm.tasks', $keep)) }}" class="block truncate rounded px-1.5 py-0.5 mt-1 text-xs {{ $task->done_at ? 'bg-gray-100 text-gray-500 line-through' : ($task->isLate() ? 'bg-red-50 text-red-800' : 'bg-[#EDF0F9]') }}" title="{{ $task->title }}">{{ $task->due_at }} {{ $task->title }}</a>@endforeach
                @foreach($leadsByDay->get($key, collect()) as $lead)<a href="{{ route('leads.show', $lead) }}" class="block truncate rounded px-1.5 py-0.5 mt-1 text-xs bg-amber-50 text-amber-900" title="Lead: {{ $lead->full_name }}">Lead: {{ $lead->full_name }}</a>@endforeach</div>@endfor
        </div></div></section>
@else
    <x-list-tools :rows="$tasks" />
<section class="card px-5 py-2"><ul class="divide-y divide-gray-100">@foreach($tasks as $task)@include('crm._task')@endforeach
        @foreach($leads as $lead)<li class="py-3 flex items-start gap-3 text-sm"><i class="ph ph-user-focus text-lg mt-0.5 text-[#4E5186]" aria-hidden="true"></i><div class="min-w-0 flex-1"><p class="font-medium">Talk to {{ $lead->full_name }}</p><p class="text-gray-600">Lead, {{ $lead->phone }}. <span class="{{ $lead->follow_up_on->lt(today()) ? 'text-red-700 font-medium' : '' }}">{{ $lead->follow_up_on->format('d M Y') }}</span></p></div><a href="{{ route('leads.show', $lead) }}" class="kade-btn kade-btn-outline kade-btn-xs shrink-0">Open</a></li>@endforeach</ul>
        @if($tasks->isEmpty() && $leads->isEmpty())<x-empty icon="ph-check-circle" title="{{ $show === 'done' ? 'Nothing done yet' : 'Nothing here' }}" subtitle="{{ $show === 'now' ? 'You are up to date.' : '' }}" />@endif</section><div class="mt-4">{{ $tasks->links() }}</div>
@endif
@include('crm._task_modal') @include('crm._done_modal')
@endsection
