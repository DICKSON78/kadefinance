@extends('layouts.app')
@section('title', 'CRM - FedhaDesk')
@section('content')
@php
    use App\Support\Money;
    $open = $board['stages']->sum(fn ($row) => $row['leads']->count());
    $came = $trend->sum('came');
    $sourceTotal = max(1, $sources->sum('all'));
    $tones = \App\Models\LeadStage::TONES;
@endphp
<x-dashboard title="CRM" subtitle="Who to talk to, and what comes of it">
    <x-slot:actions><a href="{{ route('crm.board') }}" class="kade-btn kade-btn-outline"><i class="ph ph-kanban"></i> Board</a>@can('clients.manage')<a href="{{ route('leads.index', ['new' => 1]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Lead</a>@endcan</x-slot:actions>
    <x-slot:figures>
        <x-stat-card icon="ph-check-square" label="Your tasks today" :value="number_format($tasks->count())" :hint2="$counts['late'] ? number_format($counts['late']).' late' : 'Nothing late'" :href="route('crm.tasks')" />
        <x-stat-card icon="ph-user-focus" label="Open leads" :value="number_format($open)" :hint2="number_format($counts['leads']).' to call today'" :href="route('leads.index')" />
        <x-stat-card icon="ph-money-wavy" label="They ask for" :value="Money::short($board['stages']->sum('amount'))" :hint2="'About '.Money::short($board['stages']->sum('expected')).' is likely'" :href="route('crm.board')" />
        <x-stat-card icon="ph-tray" label="Applications waiting" :value="number_format($board['applied']->count())" :hint2="Money::short($board['applied']->sum('approved_amount'))" :href="route('loans.applications')" />
    </x-slot:figures>

    <div class="grid lg:grid-cols-2 gap-4">
        <section class="card p-5"><h2 class="font-semibold">New leads</h2><p class="text-3xl font-medium tracking-tight mt-2">{{ number_format($came) }}</p><p class="text-sm text-gray-500">Last 6 months</p>
            <x-chart class="h-52 mt-4" title="New leads per month, and how many applied" :money="false" :labels="$trend->keys()" :sets="[['label' => 'Came', 'values' => $trend->pluck('came'), 'color' => '#6E72A8'], ['label' => 'Applied', 'values' => $trend->pluck('applied'), 'color' => '#F69872']]" /></section>
        <x-chart-card title="Money lent" :total="Money::short($trend->sum('lent'))" type="line" color="#F69872" :labels="$trend->keys()" :values="$trend->pluck('lent')" />
    </div>

    <div class="grid lg:grid-cols-2 gap-4">
        <section class="card p-5 flex flex-col"><div class="flex justify-between items-center gap-3"><h2 class="font-semibold">Leads by stage</h2><span class="text-sm text-gray-500">TZS</span></div>
            <x-chart class="h-56 mt-4 flex-1" title="Money asked for at each stage" :labels="$board['stages']->map(fn ($row) => $row['stage']->name.' ('.$row['leads']->count().')')" :sets="[['values' => $board['stages']->pluck('amount'), 'color' => $board['stages']->keys()->map(fn ($place) => $tones[$place % 4][0])->all()]]" /></section>
        <x-chart-card title="Talks with clients" :total="number_format($trend->sum('talks'))" color="#8FC1E3" :money="false" :labels="$trend->keys()" :values="$trend->pluck('talks')" />
    </div>

    <x-slot:rail>
        <x-donut-card title="Leads that applied" :percent="$won === null ? null : (int) $won" caption="of leads closed in 12 months" />
        @if($team->isNotEmpty())<section class="card p-4"><div class="flex justify-between items-center gap-3 mb-3"><h2 class="font-semibold">Targets, {{ today()->format('F') }}</h2><a href="{{ route('crm.targets') }}" class="text-sm font-medium text-[#4E5186] hover:underline">All</a></div><div class="space-y-3">@foreach($team->take(6) as $row)<div><div class="flex justify-between gap-3 text-sm"><span class="min-w-0 truncate">{{ $row['user']->name }}</span><span class="tabular-nums">{{ $row['part'] }}%</span></div><div class="progress mt-1.5"><div class="progress-fill {{ $row['part'] >= 100 ? 'green' : '' }}" style="width:{{ $row['part'] }}%"></div></div></div>@endforeach</div></section>
        @elseif($mine && $mine['target'])<section class="card p-4"><h2 class="font-semibold mb-3">Your target, {{ today()->format('F') }}</h2>@include('crm._reached', ['row' => $mine])</section>
        @else<x-donut-card title="Targets" :percent="null" color="#6BA8D1" :caption="'None set for '.today()->format('F')">@can('crm.manage')<a href="{{ route('crm.targets') }}" class="kade-btn kade-btn-outline kade-btn-sm mt-3">Set targets</a>@endcan</x-donut-card>@endif
        <x-rail-counts title="Waiting for you" :rows="[['Late tasks', number_format($counts['late']), route('crm.tasks')], ['Coming tasks', number_format($counts['next']), route('crm.tasks', ['show' => 'next'])], ['Leads to call', number_format($counts['leads']), route('crm.tasks')]]" />
        <section class="card p-4"><h2 class="font-semibold mb-3">Where leads come from</h2><div class="space-y-3">@forelse($sources as $row)<div><div class="flex justify-between gap-3 text-sm"><span class="min-w-0">{{ $row['name'] }}</span><span class="tabular-nums text-gray-600 whitespace-nowrap">{{ $row['all'] }}, {{ round($row['won'] / $row['all'] * 100) }}% applied</span></div><div class="progress mt-1.5"><div class="progress-fill" style="width:{{ round($row['all'] / $sourceTotal * 100) }}%"></div></div></div>@empty<p class="text-sm text-gray-500">No leads yet.</p>@endforelse</div></section>
    </x-slot:rail>
</x-dashboard>
<div class="grid lg:grid-cols-2 gap-4 mt-4">
        <section class="card p-5"><div class="flex justify-between items-center gap-3"><h2 class="font-semibold">Today</h2><a href="{{ route('crm.tasks') }}" class="text-sm font-medium text-[#4E5186] hover:underline">All tasks</a></div>
            @if($tasks->isEmpty())<x-empty icon="ph-check-circle" title="Nothing for today" subtitle="Plan a call or a visit under Tasks." />@else<ul class="divide-y divide-gray-100 mt-2">@foreach($tasks->take(6) as $task)@include('crm._task')@endforeach</ul>@endif</section>
        <section class="card p-5"><h2 class="font-semibold">Clients to win back</h2><p class="text-sm text-gray-500">They cleared their loan and did not come back.</p>
            @if($back->isEmpty())<x-empty icon="ph-smiley" title="Nobody now" subtitle="They show here two weeks after their last loan." />@else<ul class="divide-y divide-gray-100 mt-2">@foreach($back->take(6) as $loan)<li class="py-3 text-sm flex justify-between items-center gap-3"><div class="min-w-0"><a class="font-medium hover:underline" href="{{ route('crm.timeline', $loan->client) }}">{{ $loan->client->full_name }}</a><p class="text-gray-600">Cleared TZS {{ number_format($loan->disbursed_amount) }} on {{ $loan->closed_date->format('d M Y') }}</p></div>
                <form method="POST" action="{{ route('crm.tasks.store') }}" class="shrink-0">@csrf<input type="hidden" name="client_id" value="{{ $loan->client_id }}"><input type="hidden" name="kind" value="Call"><input type="hidden" name="title" value="Ask if they need a new loan"><input type="hidden" name="due_on" value="{{ today()->toDateString() }}"><button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Call today</button></form></li>@endforeach</ul>@endif</section>
    </div>
@include('crm._done_modal')
@endsection
