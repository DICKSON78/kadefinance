@extends('layouts.app')
@section('title', $template->name.' - FedhaDesk')
@section('content')
<x-page-head :title="$template->name" :subtitle="$client->full_name.($loan ? ', '.$loan->loan_no : '')" back="Back" :backUrl="$loan ? route('loans.show', $loan).'#documents' : route('clients.show', $client)" />
<form method="POST" action="{{ route('letters.store') }}" class="card p-5 max-w-3xl space-y-4">@csrf<input type="hidden" name="template" value="{{ $template->id }}"><input type="hidden" name="client" value="{{ $client->id }}">@if($loan)<input type="hidden" name="loan" value="{{ $loan->id }}">@endif
    <x-field label="Subject" name="subject" required><x-form.input id="subject" name="subject" maxlength="255" :value="old('subject', $subject)" required /></x-field>
    <x-field label="Letter" name="body" required hint="Read it before you save. A saved letter does not change any more."><x-form.textarea id="body" name="body" rows="16" maxlength="10000" required>{{ old('body', $body) }}</x-form.textarea></x-field>
    <button type="submit" class="kade-btn kade-btn-primary">Save the letter</button></form>
@endsection
