@props(['name' => null, 'class' => '', 'photo' => null, 'of' => null])

@php
    $person = \App\Support\Person::behind($of);
    $name = trim((string) ($name ?? \App\Support\Person::name($person))) ?: '?';
    $photo ??= \App\Support\Person::photo($person);
    $ring = \App\Support\Person::ring($person);
@endphp

<div class="table-avatar avatar-{{ \App\Support\Person::tone($name) }} {{ $ring }} {{ $class }}" title="{{ $name }}">
    @if($photo)<img src="{{ $photo }}" alt="" loading="lazy">@else{{ \App\Support\Person::letter($name) }}@endif
</div>
