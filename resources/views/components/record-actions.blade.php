{{-- Edit and delete buttons for a record of App\Support\Records, shown only when this person can use them now. --}}
@props(['kind', 'record', 'edit' => true, 'labels' => false])
@php
    $rule = \App\Support\Records::get($kind);
    $keeper = app(\App\Services\RecordKeeper::class);
    $may = $keeper->mayTouch(auth()->user(), $kind, $record);
    $canEdit = $may && $edit && isset($rule['fields']) && $keeper->lockedBecause($kind, $record) === null;
    $canDelete = $may && isset($rule['used']) && $keeper->keptBecause($kind, $record) === null;
    $title = $rule['title']($record);
@endphp
@if($canEdit)
    <a href="{{ route('records.edit', [$kind, $record->getKey()]) }}" class="{{ $labels ? 'kade-btn kade-btn-outline' : 'kade-icon-btn kade-icon-btn-brand' }}" title="Edit" aria-label="Edit {{ $title }}"><i class="ph ph-pencil-simple"></i>{{ $labels ? ' Edit' : '' }}</a>
@endif
@if($canDelete)
    <form method="POST" action="{{ route('records.destroy', [$kind, $record->getKey()]) }}" class="inline" data-confirm="Delete {{ $title }}? This cannot be undone.">
        @csrf @method('DELETE')
        <button type="submit" class="{{ $labels ? 'kade-btn kade-btn-outline text-red-600' : 'kade-icon-btn kade-icon-btn-red' }}" title="Delete" aria-label="Delete {{ $title }}"><i class="ph ph-trash"></i>{{ $labels ? ' Delete' : '' }}</button>
    </form>
@endif
