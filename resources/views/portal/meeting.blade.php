@extends('portal.layout')
@section('title', $meeting->title)
@section('width', $meeting->status === 'Live' ? 'max-w-7xl' : 'max-w-3xl')
@section('content')
@php $at = [$institution->code, $meeting->id]; @endphp
@if($meeting->status === 'Live')
    @include('meetings._room', ['t' => fn (string $text, array $fill = []) => __($text, $fill), 'links' => ['enter' => route('portal.meeting.enter', $at, false), 'pulse' => route('portal.meeting.pulse', $at, false), 'leave' => route('portal.meeting.leave', $at, false), 'out' => route('portal.home', $institution->code, false), 'notes' => route('portal.meeting.minutes', $at, false), 'promise' => route('portal.meeting.promise', $at, false), 'writer' => null, 'back' => route('portal.home', $institution->code), 'home' => route('portal.home', $institution->code)]])
@else
<a href="{{ route('portal.home', $institution->code) }}" class="text-sm inline-flex items-center gap-1 mb-3"><i class="ph ph-arrow-left"></i> {{ __('Back') }}</a>
<h1 class="text-2xl font-semibold">{{ $meeting->title }}</h1><p class="text-gray-600 mb-5">{{ $meeting->group->name }}</p>
<section class="card p-5 mb-4 text-sm space-y-2"><div class="flex justify-between gap-3"><span>{{ __('Day') }}</span><strong>{{ $meeting->starts_at->format('d/m/Y, H:i') }}</strong></div><div class="flex justify-between gap-3"><span>{{ __('Held by') }}</span><strong>{{ $meeting->host?->name ?? '-' }}</strong></div>
    @if($meeting->agenda)<div class="pt-2"><span>{{ __('Agenda') }}</span><p class="whitespace-pre-line font-medium mt-1">{{ $meeting->agenda }}</p></div>@endif
    @if($meeting->status === 'Cancelled')<p class="text-red-700 font-medium pt-2">{{ __('This meeting was cancelled.') }} {{ $meeting->cancel_reason }}</p>@endif</section>
@if($meeting->status === 'Planned')
<section class="card p-5"><h2 class="font-semibold mb-3">{{ __('Will you come?') }}</h2><form method="POST" action="{{ route('portal.meeting.answer', $at) }}" class="grid grid-cols-2 gap-2">@csrf<button type="submit" name="answer" value="yes" class="kade-btn justify-center {{ $me->answer === 'yes' ? 'kade-btn-primary' : 'kade-btn-outline' }}">{{ __('Yes') }}</button><button type="submit" name="answer" value="no" class="kade-btn justify-center {{ $me->answer === 'no' ? 'kade-btn-primary' : 'kade-btn-outline' }}">{{ __('No') }}</button></form><p class="text-sm text-gray-600 mt-4">{{ __('The door opens on this page when the meeting starts.') }}</p></section>
@if($meeting->starts_at->lt(now()->addMinutes(20)))<script>setTimeout(() => location.reload(), 30000);</script>@endif
@elseif($meeting->status === 'Ended')
<section class="card p-5 mb-4"><h2 class="font-semibold mb-2">{{ __('Minutes') }}</h2><p class="text-sm">{!! $meeting->minutes ? \App\Support\MinuteText::html($meeting->minutes) : e(__('Nothing was written.')) !!}</p></section>
@if($meeting->tasks->isNotEmpty())<section class="card p-5"><h2 class="font-semibold mb-2">{{ __('Who does what') }}</h2><ul class="divide-y divide-gray-100 text-sm">@foreach($meeting->tasks as $task)<li class="py-2.5 flex justify-between gap-3"><span><b class="font-medium block">{{ $task->what }}</b><span class="text-gray-600">{{ $task->who }}</span></span><span class="whitespace-nowrap">{{ $task->due_on?->format('d/m/Y') }}</span></li>@endforeach</ul></section>@endif
@endif
@endif
@endsection
