@extends('layouts.app')
@section('title', 'Follow-ups - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'meet'])
<x-page-head title="Follow-ups" subtitle="What was promised at meetings" />
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['open' => 'Not done', 'done' => 'Done'] as $key => $label)<a href="{{ route('meet.tasks', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$tasks" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-check-square">What was promised</th><th>Who</th><th>By</th><th data-mark="ph-video-camera">Meeting</th><th></th></tr></thead><tbody>
    @forelse($tasks as $task)<tr><td class="font-medium">{{ $task->what }}</td><td>@if($task->user)<x-person :of="$task->user" :sub="$task->user_id === auth()->id() ? 'You' : null" />@else{{ $task->who ?? 'Nobody' }}@endif</td><td class="whitespace-nowrap {{ $task->isLate() ? 'text-red-700 font-medium' : '' }}">{{ $task->due_on?->format('d M Y') ?? 'No day' }}</td><td><a href="{{ route('meet.show', $task->meeting) }}" class="text-[#4E5186] hover:underline">{{ $task->meeting->title }}</a></td>
        <td class="text-right"><form method="POST" action="{{ route('meet.tasks.done', $task) }}">@csrf @method('PUT')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">{{ $task->done_at ? 'Open again' : 'Done' }}</button></form></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-check-square" :title="$show === 'done' ? 'Nothing is done yet' : 'Nothing waits for you'" subtitle="The host writes them down during the meeting." /></td></tr>@endforelse</tbody></table></div>@if($tasks->hasPages())<div class="px-5 py-4">{{ $tasks->links() }}</div>@endif</section>
@endsection
