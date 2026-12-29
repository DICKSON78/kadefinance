@extends('layouts.app')
@section('title', $survey->name.' - FedhaDesk')
@section('content')
<x-page-head :title="e($survey->name)" :subtitle="e($client->full_name)" back="1" :backUrl="route('clients.show', $client)" />
<form method="POST" action="{{ route('surveys.answer', [$survey, $client]) }}" class="max-w-3xl space-y-4">@csrf
    <section class="card p-5"><div class="max-w-xs"><x-field label="Date" name="taken_on" required><x-form.input type="date" id="taken_on" name="taken_on" max="{{ today()->toDateString() }}" value="{{ old('taken_on', today()->toDateString()) }}" required /></x-field></div></section>
    @foreach(collect($survey->questions)->groupBy('part', preserveKeys: true) as $part => $questions)<section class="card p-5 space-y-6">@if($part)<h2 class="font-semibold">{{ $part }}</h2>@endif
        @foreach($questions as $i => $question)<fieldset><legend class="text-sm font-medium mb-2">{{ $i + 1 }}. {{ $question['text'] }}</legend><div class="space-y-2">@foreach($question['answers'] as $j => $answer)<label class="flex items-center gap-3 text-sm rounded-lg border border-gray-200 px-3 py-2.5 cursor-pointer"><input type="radio" name="answers[{{ $i }}]" value="{{ $j }}" @checked(old('answers.'.$i) === (string) $j) required> {{ $answer['text'] }}</label>@endforeach</div></fieldset>@endforeach
    </section>@endforeach
    <div class="flex justify-end"><button class="kade-btn kade-btn-primary">Save answers</button></div>
</form>
@endsection
