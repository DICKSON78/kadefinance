@extends('layouts.app')
@section('title', ($survey->exists ? $survey->name : 'New survey').' - FedhaDesk')
@section('content')
@php
    $questions = array_values(old('questions', $survey->questions ?? []));
    $bands = array_values(old('bands', $survey->bands ?? []));
@endphp
<x-page-head :title="$survey->exists ? e($survey->name) : 'New survey'" back="1" :backUrl="$survey->exists ? route('surveys.show', $survey) : route('surveys.index')" />
@if($used ?? false)<div class="notice notice-info mb-4">Clients answered this survey already. If you change a question, a new survey is made and this one is closed.</div>@endif
<form method="POST" action="{{ $survey->exists ? route('surveys.update', $survey) : route('surveys.store') }}" class="space-y-4"
    x-data="{ next: 1, questions: [], bands: [], keyed(list) { return list.map(item => ({ ...item, key: this.next++ })) },
        get least() { return this.questions.reduce((sum, q) => sum + Math.min(...q.answers.map(a => Number(a.points) || 0)), 0) }, get most() { return this.questions.reduce((sum, q) => sum + Math.max(...q.answers.map(a => Number(a.points) || 0)), 0) } }"
    x-init="questions = keyed(@js($questions)).map(q => ({ ...q, answers: keyed(Object.values(q.answers ?? [])) })); bands = keyed(@js($bands))">@csrf @if($survey->exists)@method('PUT')@endif
    <section class="card p-5"><div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Name" name="name" required><x-form.input id="name" name="name" value="{{ old('name', $survey->name) }}" maxlength="100" required /></x-field>
        <x-field label="What it is for" name="description"><x-form.input id="description" name="description" value="{{ old('description', $survey->description) }}" maxlength="500" /></x-field>
        <x-field label="Open from" name="starts_on"><x-form.input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', $survey->starts_on?->toDateString()) }}" /></x-field>
        <x-field label="Open until" name="ends_on"><x-form.input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on', $survey->ends_on?->toDateString()) }}" /></x-field>
    </div>@if($survey->exists)<label class="flex items-center gap-3 text-sm mt-4"><input type="checkbox" name="is_active" value="1" @checked($survey->is_active)> Open for answers</label>@endif</section>
    <template x-for="(q, i) in questions" :key="q.key"><section class="card p-5 space-y-3">
        <div class="flex items-center justify-between gap-3"><h2 class="font-semibold">Question <span x-text="i + 1"></span></h2><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" x-show="questions.length > 1" @click="questions.splice(i, 1)">Remove</button></div>
        <div class="grid sm:grid-cols-[14rem_1fr] gap-3"><input :name="`questions[${i}][part]`" x-model="q.part" class="kade-input" maxlength="100" placeholder="Part, e.g. Household" aria-label="Part of the survey"><input :name="`questions[${i}][text]`" x-model="q.text" class="kade-input" maxlength="300" placeholder="Question" aria-label="Question" required></div>
        <template x-for="(a, j) in q.answers" :key="a.key"><div class="grid grid-cols-[1fr_6rem_auto] gap-2 items-center"><input :name="`questions[${i}][answers][${j}][text]`" x-model="a.text" class="kade-input" maxlength="200" placeholder="Answer" aria-label="Answer" required><input type="number" :name="`questions[${i}][answers][${j}][points]`" x-model="a.points" class="kade-input" aria-label="Points" required><button type="button" class="kade-icon-btn" title="Remove answer" :disabled="q.answers.length < 3" @click="q.answers.splice(j, 1)"><i class="ph ph-x"></i></button></div></template>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="q.answers.push({ text: '', points: 0, key: next++ })"><i class="ph ph-plus"></i> Add answer</button>
    </section></template>
    <button type="button" class="kade-btn kade-btn-outline" @click="questions.push({ part: questions.at(-1)?.part ?? '', text: '', key: next++, answers: [{ text: '', points: 0, key: next++ }, { text: '', points: 0, key: next++ }] })"><i class="ph ph-plus"></i> Add question</button>
    <section class="card p-5 space-y-3"><h2 class="font-semibold">What the score means</h2><p class="text-sm text-gray-600">These questions give <span x-text="least"></span> to <span x-text="most"></span> points.</p>
        <template x-for="(b, i) in bands" :key="b.key"><div class="grid grid-cols-2 sm:grid-cols-[1fr_6rem_6rem_9rem_auto] gap-2 items-center"><input :name="`bands[${i}][name]`" x-model="b.name" class="kade-input col-span-2 sm:col-span-1" maxlength="100" placeholder="e.g. Very likely poor" aria-label="Result" required><input type="number" :name="`bands[${i}][from]`" x-model="b.from" class="kade-input" placeholder="From" aria-label="From points" required><input type="number" :name="`bands[${i}][to]`" x-model="b.to" class="kade-input" placeholder="To" aria-label="To points" required><input type="number" step="any" min="0" max="100" :name="`bands[${i}][likelihood]`" x-model="b.likelihood" class="kade-input" placeholder="Likelihood %" aria-label="Likelihood in percent"><button type="button" class="kade-icon-btn" title="Remove" @click="bands.splice(i, 1)"><i class="ph ph-x"></i></button></div></template>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="bands.push({ name: '', from: bands.length ? Number(bands.at(-1).to) + 1 : least, to: most, likelihood: '', key: next++ })"><i class="ph ph-plus"></i> Add result</button>
    </section>
    <div class="flex justify-end"><button class="kade-btn kade-btn-primary">Save</button></div>
</form>
@endsection
