{{-- The banner of one record. A person shows their picture; anything else shows an icon or its first letters.
     Facts are [icon, text]; an empty text is left out. --}}
@props(['of' => null, 'icon' => null, 'letters' => null, 'title', 'over' => null, 'facts' => [], 'status' => null, 'tone' => 'gray', 'level' => 2])

@php
    $person = \App\Support\Person::behind($of);
    $photo = \App\Support\Person::photo($person);
    $name = trim(\App\Support\Person::name($person)) ?: '?';
    $first = fn (string $text) => mb_strtoupper(collect(preg_split('/\s+/', trim($text)))->filter()->pipe(fn ($words) => $words->count() > 1 ? collect([$words->first(), $words->last()]) : $words)->map(fn (string $word) => mb_substr($word, 0, 1))->implode(''));
@endphp

<div {{ $attributes->class('hero-card mb-4') }}>
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar is-face {{ \App\Support\Person::ring($person) }} {{ $person && ! $photo ? 'is-letter avatar-'.\App\Support\Person::tone($name) : '' }} !w-24 !h-24">@if($photo)<img src="{{ $photo }}" alt="{{ $name }}">@elseif($person){{ \App\Support\Person::letter($name) }}@elseif($icon)<i class="ph {{ $icon }}"></i>@else{{ $letters ?? $first($title) }}@endif</div>
        <div class="flex-1 min-w-0">
            @if($over)<p class="hero-subtitle mb-1">{{ mb_strtoupper($over) }}</p>@endif
            <h{{ $level }} class="hero-title">{{ $title }}</h{{ $level }}>
            <div class="hero-meta">@foreach($facts as [$mark, $text])@if(filled($text))<span><i class="ph {{ $mark }}"></i> {{ $text }}</span>@endif @endforeach</div>
        </div>
        <div class="hero-actions flex flex-wrap items-center gap-2">{{ $slot }}@if($status)<span class="badge badge-{{ $tone }}">{{ $status }}</span>@endif</div>
    </div>
</div>
