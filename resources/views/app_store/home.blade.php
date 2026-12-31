@extends('layouts.app')

@section('title', 'Apps - FedhaDesk')
@section('launcher', true)

@section('content')
@php
    $user = auth()->user();
    $greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening');
@endphp
<div class="max-w-6xl mx-auto sm:pt-4">
    <x-hero :of="$user" :title="$greeting.', '.$user->firstName()" :level="1" :over="$institution?->name ?? 'FedhaDesk platform'" :facts="[['ph-identification-badge', $user->roles->pluck('name')->implode(', ')], ['ph-buildings', $user->branch?->name], ['ph-squares-four', count($apps).' '.Str::plural('app', count($apps))]]" />

    <nav class="home-starts" aria-label="Start here">
        @foreach($starts as [$route, $label, $icon, $hint])
            <a href="{{ route($route) }}" class="stat-card home-start"><i class="ph-fill {{ $icon }}"></i><span class="min-w-0 flex-1"><b>{{ $label }}</b><small>{{ $hint }}</small></span><i class="ph ph-arrow-right home-start-go"></i></a>
        @endforeach
    </nav>

    @if($institution)
        <section class="card home-waiting">
            <h2 class="font-semibold">Waiting for you</h2>
            @if($waiting)
                <ul>
                    @foreach($waiting as $item)
                        <li><a href="{{ $item['url'] }}">
                            <b class="home-waiting-count">{{ Str::before($item['title'], ' ') }}</b>
                            <span class="min-w-0 flex-1"><b class="block font-semibold">{{ Str::ucfirst(Str::after($item['title'], ' ')) }}</b><span class="text-[.8125rem] text-gray-600">{{ $item['body'] }}</span></span>
                        </a></li>
                    @endforeach
                </ul>
            @else
                <p class="home-waiting-none"><i class="ph-fill ph-check-circle"></i> Nothing now. You are up to date.</p>
            @endif
        </section>
    @endif

    @if($wanted)
    <section class="card p-6 mt-6" role="status">
        <h2 class="text-lg font-semibold">Which institution?</h2>
        <p class="text-gray-600 mt-1">{{ $wanted['app'] ? config("apps.{$wanted['app']}.name") : 'That page' }} is about one institution at a time. Choose it, and the page opens.</p>
        <div class="flex flex-wrap gap-2 mt-4">@forelse($choices as $choice)<form method="POST" action="{{ route('saas.context.set') }}">@csrf<input type="hidden" name="institution_id" value="{{ $choice->id }}"><button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-bank"></i> {{ $choice->name }}</button></form>@empty<p class="text-sm">No institution has this app.</p>@endforelse</div>
    </section>
    @endif

    <h2 class="text-lg font-semibold mt-8 mb-5">Your apps</h2>
    <nav class="phone-apps" aria-label="Your apps">
        @foreach($apps as $app)
            <a href="{{ $app['url'] }}" class="phone-app tint-{{ ($loop->index + intdiv($loop->index, 4)) % 4 }}" title="{{ $app['name'] }}"><span class="phone-app-icon"><i class="ph-fill {{ $app['icon'] }}"></i></span><span>{{ $app['name'] }}</span></a>
        @endforeach
        @can('apps.manage')
            <a href="{{ route('app.store.index') }}" class="phone-app is-store" title="Add or remove apps"><span class="phone-app-icon"><i class="ph ph-plus"></i></span><span>App Store</span></a>
        @endcan
    </nav>
</div>
@endsection
