@extends('layouts.app')

@section('title', 'Edit '.$rule['name'].' - FedhaDesk')

@section('content')
<x-page-head title="Edit {{ $rule['name'] }}" subtitle="{{ $rule['title']($record) }}" back="1" backUrl="{{ $back }}" />

<form method="POST" action="{{ route('records.update', [$kind, $record->getKey()]) }}" class="card p-5 max-w-3xl">
    @csrf @method('PUT')
    @include('records._fields')
    <div class="flex justify-end gap-3 mt-6">
        <a href="{{ $back }}" class="kade-btn kade-btn-outline">Cancel</a>
        <button type="submit" class="kade-btn kade-btn-primary">Save</button>
    </div>
</form>
@endsection
