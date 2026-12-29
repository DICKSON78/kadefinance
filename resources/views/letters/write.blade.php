@extends('layouts.app')
@section('title', ($letter->letter_no ?? 'New letter').' - FedhaDesk')
@section('content')
@php $isNew = ! $letter->exists; $maySign = auth()->user()->can('letters.sign'); $html = old('html') !== null ? \App\Support\SafeHtml::clean((string) old('html')) : $letter->words(); $letter->setRelation('institution', $institution); @endphp
<style>@include('letters._sheet_css')</style>
<form method="POST" action="{{ $isNew ? route('letters.store') : route('letters.update', $letter) }}" class="ltr is-two" x-data="letterEditor()" @submit="keep()">@csrf @if(! $isNew) @method('PUT') @endif
    @if($isNew && $template)<input type="hidden" name="template" value="{{ $template->id }}">@endif
    @if($isNew && $client)<input type="hidden" name="client" value="{{ $client->id }}">@endif
    @if($isNew && $loan)<input type="hidden" name="loan" value="{{ $loan->id }}">@endif
    <div class="min-w-0">@include('letters._tools')
        <div class="ltr-paper"><div class="sheet">@include('letters._sheet', ['part' => 'start'])
            <table class="s-ref"><tr><td>Ref: <b>{{ $letter->letter_no ?? 'given when kept' }}</b></td><td style="text-align:right">{{ today()->format('d F Y') }}</td></tr></table>
            <div class="s-to"><input name="to_name" class="ltr-in font-bold" value="{{ old('to_name', $letter->to_name) }}" maxlength="255" placeholder="Name of who gets it" aria-label="Name of who gets it" required><textarea name="to_address" class="ltr-in" rows="2" maxlength="500" placeholder="Address" aria-label="Address">{{ old('to_address', $letter->to_address) }}</textarea></div>
            <div class="flex items-baseline gap-1.5"><b>RE:</b><input name="subject" class="ltr-in font-bold uppercase" value="{{ old('subject', $letter->subject) }}" maxlength="255" placeholder="Subject" aria-label="Subject" required></div>
            <div class="s-words ltr-words" contenteditable="true" role="textbox" aria-multiline="true" aria-label="Letter" data-empty="Dear Sir or Madam, …" x-ref="editor" @keyup="look()" @mouseup="look()" @input="keep()" @paste.prevent="paste($event)">{!! $html !!}</div><input type="hidden" name="html" x-ref="html" value="{{ $html }}">
            <div class="ltr-end">@include('letters._sheet', ['part' => 'end'])</div></div></div></div>
    <aside class="ltr-rail"><section class="card p-5 space-y-4">
        @if($client)<p class="text-sm">About <a class="font-medium hover:underline" href="{{ route('clients.show', $client) }}">{{ $client->full_name }}</a>{{ $loan ? ', '.$loan->loan_no : '' }}</p>@endif
        <x-field label="Email of who gets it" name="to_email"><x-form.input id="to_email" name="to_email" type="email" maxlength="255" :value="old('to_email', $letter->to_email)" /></x-field>
        <x-field label="Copy to" name="copies_to"><x-form.input id="copies_to" name="copies_to" maxlength="500" :value="old('copies_to', $letter->copies_to)" placeholder="Names on the letter" /></x-field>
        <x-field label="Who signs it" name="signer_id"><x-form.select id="signer_id" name="signer_id">@if($signers->isEmpty())<option value="">Nobody may sign yet</option>@endif @foreach($signers as $one)<option value="{{ $one->id }}" @selected(old('signer_id', $letter->signer_id ?? ($maySign ? auth()->id() : null)) == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field></section>
        <section class="card p-5"><div class="ltr-doings !mt-0">
            @if($maySign)<button type="submit" name="do" value="sign" class="kade-btn kade-btn-primary w-full"><i class="ph ph-signature"></i> Sign it myself now</button>@endif
            <button type="submit" name="do" value="ask" class="kade-btn {{ $maySign ? 'kade-btn-outline' : 'kade-btn-primary' }} w-full"><i class="ph ph-paper-plane-tilt"></i> Send for signature</button>
            <button type="submit" name="do" value="draft" class="kade-btn kade-btn-outline w-full"><i class="ph ph-note-pencil"></i> Keep as draft</button></div></section></aside>
</form>
@endsection
