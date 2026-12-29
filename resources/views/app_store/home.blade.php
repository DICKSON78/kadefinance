@extends('layouts.app')

@section('title', 'Apps - FedhaDesk')
@section('launcher', true)

@section('content')
@php
    $user = auth()->user();
    $greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening');
    $starts = array_filter($institution?->isInsurer() ? [
        ['ins.policies.create', 'New quotation', 'ph-file-plus', 'ins.underwrite'],
        ['ins.claims.create', 'Report a claim', 'ph-first-aid-kit', 'ins.claims'],
        ['ins.premium', 'Receive premium', 'ph-money', 'ins.cash'],
    ] : [
        ['loans.create', 'New loan', 'ph-money-wavy', 'loans.apply'],
        ['clients.create', 'New borrower', 'ph-user-plus', 'clients.manage'],
        ['loans.active', 'Receive payment', 'ph-money', 'loans.repay'],
    ], fn (array $start) => $institution && $user->can($start[3]));
@endphp
<div class="max-w-6xl mx-auto sm:pt-4">
    <section class="hero-card flex flex-wrap items-center justify-between gap-x-8 gap-y-5">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold">{{ $greeting }}, {{ Str::before($user->name, ' ') }}</h1>
            <p class="hero-subtitle mt-1">{{ $institution?->name ?? 'FedhaDesk platform' }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('dashboard') }}" class="kade-btn kade-btn-primary"><i class="ph ph-gauge"></i> Dashboard</a>
            @foreach($starts as [$route, $label, $icon])
                <a href="{{ route($route) }}" class="kade-btn kade-btn-outline"><i class="ph {{ $icon }}"></i> {{ $label }}</a>
            @endforeach
        </div>
        @if($waiting)
            <ul class="w-full grid sm:grid-cols-2 gap-3">
                @foreach($waiting as $item)
                    <li><a href="{{ $item['url'] }}" class="flex items-center gap-3 bg-white rounded-xl px-4 py-3 text-inherit no-underline hover:shadow-md transition-shadow">
                        <i class="ph-fill {{ $item['icon'] }} text-xl text-[#5F6299]"></i>
                        <span class="min-w-0 flex-1"><b class="block font-semibold">{{ $item['title'] }}</b><span class="text-sm text-gray-600">{{ $item['body'] }}</span></span>
                        <i class="ph ph-arrow-right text-gray-500"></i>
                    </a></li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($wanted)
    <section class="card p-6 mt-6" role="status">
        <h2 class="text-lg font-semibold">Which institution?</h2>
        <p class="text-gray-600 mt-1">{{ $wanted['app'] ? config("apps.{$wanted['app']}.name") : 'That page' }} is about one institution at a time. Choose it, and the page opens.</p>
        <div class="flex flex-wrap gap-2 mt-4">@forelse($choices as $choice)<form method="POST" action="{{ route('saas.context.set') }}">@csrf<input type="hidden" name="institution_id" value="{{ $choice->id }}"><button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-bank"></i> {{ $choice->name }}</button></form>@empty<p class="text-sm">No institution has this app.</p>@endforelse</div>
    </section>
    @endif

    <h2 class="text-lg font-semibold mt-8 mb-4">Your apps</h2>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach($apps as $app)
            <section class="app-card">
                <span class="app-card-icon"><i class="ph-fill {{ $app['icon'] }}"></i></span>
                <div class="min-w-0">
                    <h3><a href="{{ $app['url'] }}" class="app-card-link">{{ $app['name'] }}</a></h3>
                    <ul class="app-card-screens">
                        @foreach(collect($app['entries'])->unique(fn ($entry) => $entry['section'] ?? $entry['route'])->take(3) as $entry)
                            <li><a href="{{ route($entry['route']) }}">{{ $entry['label'] }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </section>
        @endforeach
        @can('apps.manage')
            <a href="{{ route('app.store.index') }}" class="app-card app-card-add">
                <span class="app-card-icon"><i class="ph ph-plus"></i></span>
                <span><b class="block font-semibold">App Store</b><span class="text-sm text-gray-600">Add or remove apps</span></span>
            </a>
        @endcan
    </div>
</div>
@endsection
