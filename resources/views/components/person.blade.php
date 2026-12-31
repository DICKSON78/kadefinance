{{-- One person in a table: picture with the ring of their gender, the name, and the number under it. --}}
@props(['of' => null, 'href' => null, 'sub' => null, 'empty' => '—'])

@php
    $person = \App\Support\Person::behind($of);
    $sub ??= \App\Support\Person::number($person);
@endphp

@if($person)
<div class="cell-client"><x-avatar :of="$person" /><div>@if($href)<a href="{{ $href }}" class="hover:underline"><strong>{{ \App\Support\Person::name($person) }}</strong></a>@else<strong>{{ \App\Support\Person::name($person) }}</strong>@endif<small>{{ $sub ?: '—' }}</small>{{ $slot }}</div></div>
@else{{ $empty }}
@endif
