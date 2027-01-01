@extends('layouts.app')

@section('title', 'Apps - FedhaDesk')
@section('launcher', true)

@section('content')
@php
    $user = auth()->user();
    $greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<div class="home-fit max-w-6xl mx-auto sm:pt-4" x-data="appPages({{ count($apps) }})" @resize.window.debounce.150ms="fit()">
    <x-hero :of="$user" :title="$greeting.', '.$user->firstName()" :level="1" :over="$institution?->name ?? 'FedhaDesk platform'" :facts="[['ph-identification-badge', $user->roles->pluck('name')->implode(', ')], ['ph-buildings', $user->branch?->name], ['ph-squares-four', count($apps).' '.Str::plural('app', count($apps))]]">
        @can('apps.manage')<a href="{{ route('app.store.index') }}" class="phone-app is-store" title="Add or remove apps" data-audit><span class="phone-app-icon"><i class="ph ph-plus"></i></span><span>App Store</span></a>@endcan
    </x-hero>

    <nav class="home-starts" aria-label="Start here">
        @foreach($starts as [$route, $label, $icon, $hint])
            <a href="{{ route($route) }}" class="stat-card home-start"><i class="ph-fill {{ $icon }}"></i><span class="min-w-0 flex-1"><b>{{ $label }}</b><small>{{ $hint }}</small></span><i class="ph ph-arrow-right home-start-go"></i></a>
        @endforeach
    </nav>

    @if($institution)
        <section class="card home-waiting">
            {{-- Never more than two rows; the bell holds the whole list. --}}
            <div class="flex items-center justify-between gap-3"><h2 class="font-semibold">Waiting for you</h2>@if(count($waiting) > 4)<button type="button" @class(['home-waiting-all', 'is-many' => count($waiting) > 8]) x-data data-audit @click.stop="$dispatch('open-alerts')">See all {{ count($waiting) }}</button>@endif </div>
            @if($waiting)
                <ul>
                    @foreach($waiting as $item)
                        @php($counted = ctype_digit(Str::before($item['title'], ' ')))
                        <li><a href="{{ $item['url'] }}" title="{{ $item['title'].'. '.$item['body'] }}">
                            <b class="home-waiting-count">@if($counted){{ Str::before($item['title'], ' ') }}@else<i class="ph {{ $item['icon'] }}"></i>@endif</b>
                            <span class="min-w-0 flex-1"><b class="home-waiting-what">{{ $counted ? Str::ucfirst(Str::after($item['title'], ' ')) : $item['title'] }}</b><span class="home-waiting-why">{{ $item['body'] }}</span></span>
                        </a></li>
                    @endforeach
                </ul>
            @else
                <p class="home-waiting-none"><i class="ph-fill ph-check-circle"></i> Nothing now. You are up to date.</p>
            @endif
        </section>
    @endif


    {{-- Two rows on a page; how many that is depends on the width. Without the script all of them show. --}}
    <section class="home-apps" @touchstart.passive="from = $event.changedTouches[0].clientX" @touchend.passive="swipe($event.changedTouches[0].clientX)">
        <div class="flex items-center justify-between gap-3 mt-8 mb-5"><h2 class="text-lg font-semibold">Your apps</h2><p class="text-sm text-gray-600" x-show="pages > 1" x-cloak aria-live="polite">Page <span x-text="page + 1"></span> of <span x-text="pages"></span></p></div>
        <nav class="phone-apps" :class="{ 'is-ready': true, 'is-paged': pages > 1 }" aria-label="Your apps">
            @foreach($apps as $app)
                <a href="{{ $app['url'] }}" x-show="shows({{ $loop->index }})" class="phone-app tint-{{ ($loop->index + intdiv($loop->index, 4)) % 4 }}" title="{{ $app['name'] }}"><span class="phone-app-icon"><i class="ph-fill {{ $app['icon'] }}"></i></span><span>{{ $app['name'] }}</span></a>
            @endforeach
        </nav>
    </section>
    {{-- Stays at the foot of the window, so the next page is reached without scrolling. --}}
    <div class="app-dots" x-show="pages > 1" x-cloak role="group" aria-label="Pages of apps">
        <button type="button" class="app-turn" @click="go(page - 1)" :disabled="page === 0" aria-label="Page before"><i class="ph ph-caret-left"></i></button>
        <template x-for="one in pages" :key="one"><button type="button" class="app-dot" :class="page === one - 1 && 'is-on'" @click="go(one - 1)" :aria-label="`Page ${one}`" :aria-current="page === one - 1 ? 'page' : null"></button></template>
        <button type="button" class="app-turn" @click="go(page + 1)" :disabled="page === pages - 1" aria-label="Next page"><i class="ph ph-caret-right"></i></button>
    </div>
</div>
@endsection
