{{-- The banner of one record. A person shows their picture; anything else shows an icon or its first letters.
     Facts are [icon, text]; an empty text is left out. --}}
@props(['of' => null, 'icon' => null, 'letters' => null, 'title', 'over' => null, 'facts' => [], 'status' => null, 'tone' => 'gray', 'level' => 2, 'profile' => null])

@php
    $person = \App\Support\Person::behind($of);
    $photo = \App\Support\Person::photo($person);
    // On the banner of whoever is signed in stand the buttons to change their own picture and details.
    $isMe = $person instanceof \App\Models\User && $person->is(auth()->user());
    $name = trim(\App\Support\Person::name($person)) ?: '?';
    $first = fn (string $text) => mb_strtoupper(collect(preg_split('/\s+/', trim($text)))->filter()->pipe(fn ($words) => $words->count() > 1 ? collect([$words->first(), $words->last()]) : $words)->map(fn (string $word) => mb_substr($word, 0, 1))->implode(''));
@endphp

<div {{ $attributes->class('hero-card mb-4') }}>
    <div class="flex flex-col sm:flex-row sm:flex-wrap xl:flex-nowrap items-start sm:items-center gap-5">
        <div class="relative flex-none"><div class="hero-avatar is-face {{ \App\Support\Person::ring($person) }} {{ $person && ! $photo ? 'is-letter avatar-'.\App\Support\Person::tone($name) : '' }} !w-24 !h-24">@if($photo)<img src="{{ $photo }}" alt="{{ $name }}">@elseif($person){{ \App\Support\Person::letter($name) }}@elseif($icon)<i class="ph {{ $icon }}"></i>@else{{ $letters ?? $first($title) }}@endif</div>
            @if($isMe)<button type="button" class="hero-change hero-camera" data-audit onclick="openModal('myPhoto')" title="Change your picture" aria-label="Change your picture"><i class="ph-fill ph-camera"></i></button>@endif
        </div>
        <div class="flex-1 min-w-0 sm:min-w-[18rem]">
            @if($over)<p class="hero-subtitle mb-1">{{ mb_strtoupper($over) }}</p>@endif
            <div class="flex items-center gap-2.5"><h{{ $level }} class="hero-title min-w-0">{{ $title }}</h{{ $level }}>@if($isMe)<button type="button" class="hero-change" data-audit onclick="openModal('myDetails')" title="Edit your details" aria-label="Edit your details"><i class="ph ph-pencil-simple"></i></button>@endif </div>
            <div class="hero-meta">@foreach($facts as [$mark, $text])@if(filled($text))<span><i class="ph {{ $mark }}"></i> {{ $text }}</span>@endif @endforeach</div>
        </div>
        @if($profile)<div class="hero-profile {{ $profile['enough'] ? 'is-enough' : '' }}"><p><span>Profile</span> <b>{{ $profile['percent'] }}%</b></p>
            <div class="profile-line" role="progressbar" aria-label="Profile" aria-valuenow="{{ $profile['percent'] }}" aria-valuemin="0" aria-valuemax="100"><i style="width:{{ $profile['percent'] }}%"></i></div>
            <p class="hero-profile-note">{{ $profile['percent'] === 100 ? 'Everything is filled in' : ($profile['enough'] ? 'Enough for a loan' : 'A loan needs '.$profile['needed'].'%') }}</p></div>@endif
        <div class="hero-actions flex flex-wrap items-center gap-2">{{ $slot }}@if($status)<span class="badge badge-{{ $tone }}">{{ $status }}</span>@endif</div>
    </div>
</div>
@if($isMe) @include('partials.my-account') @endif
