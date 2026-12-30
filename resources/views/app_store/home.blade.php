@extends('layouts.app')

@section('title', 'Apps - FedhaDesk')
@section('launcher', true)

@section('content')
@php
    $user = auth()->user();
    $greeting = now()->hour < 12 ? 'Good morning' : (now()->hour < 17 ? 'Good afternoon' : 'Good evening');
    $starts = array_filter(match (true) {
        ! $institution => [
            ['saas.institutions', 'Tenants', 'ph-bank', 'platform.manage'],
            ['saas.plans', 'Plans and prices', 'ph-tag', 'platform.manage'],
            ['saas.payments', 'Payments', 'ph-credit-card', 'platform.manage'],
        ],
        $institution->isInsurer() => [
            ['ins.policies.create', 'New quotation', 'ph-file-plus', 'ins.underwrite'],
            ['ins.claims.create', 'Report a claim', 'ph-first-aid-kit', 'ins.claims'],
            ['ins.premium', 'Receive premium', 'ph-money', 'ins.cash'],
        ],
        default => [
            ['loans.create', 'New loan', 'ph-money-wavy', 'loans.apply'],
            ['clients.create', 'New borrower', 'ph-user-plus', 'clients.manage'],
            ['loans.active', 'Receive payment', 'ph-money', 'loans.repay'],
        ],
    }, fn (array $start) => $user->can($start[3]));
    // Nine tiles to a page; the App Store tile takes a place like any other.
    $perPage = 9;
    $pages = (int) ceil((count($apps) + ($user->can('apps.manage') ? 1 : 0)) / $perPage);
@endphp
<div class="max-w-6xl mx-auto sm:pt-4">
    <section @class(['home-hero', 'home-hero-split' => $institution])>
        <div class="home-hero-main">
            <div class="min-w-0">
                <h1 class="text-2xl sm:text-[1.75rem] leading-tight font-semibold">{{ $greeting }}, {{ $user->firstName() }}</h1>
                <p class="hero-subtitle mt-1.5">{{ $institution?->name ?? 'FedhaDesk platform' }}</p>
            </div>
            <nav class="home-starts" aria-label="Start here">
                <a href="{{ route('dashboard') }}" class="home-start home-start-main"><i class="ph-fill ph-gauge"></i> Dashboard</a>
                @foreach($starts as [$route, $label, $icon])
                    <a href="{{ route($route) }}" class="home-start"><i class="ph-fill {{ $icon }}"></i> {{ $label }}</a>
                @endforeach
            </nav>
        </div>
        @if($institution)
            <div class="home-waiting">
                <h2 class="font-semibold">Waiting for you</h2>
                @if($waiting)
                    <ul>
                        @foreach($waiting as $item)
                            <li><a href="{{ $item['url'] }}">
                                <b class="home-waiting-count">{{ Str::before($item['title'], ' ') }}</b>
                                <span class="min-w-0 flex-1"><b class="block font-semibold">{{ Str::ucfirst(Str::after($item['title'], ' ')) }}</b><span class="text-[.8125rem] text-gray-600">{{ $item['body'] }}</span></span>
                                <i class="ph ph-caret-right text-gray-500"></i>
                            </a></li>
                        @endforeach
                    </ul>
                @else
                    <p class="home-waiting-none"><i class="ph-fill ph-check-circle"></i> Nothing now. You are up to date.</p>
                @endif
            </div>
        @endif
    </section>

    @if($wanted)
    <section class="card p-6 mt-6" role="status">
        <h2 class="text-lg font-semibold">Which institution?</h2>
        <p class="text-gray-600 mt-1">{{ $wanted['app'] ? config("apps.{$wanted['app']}.name") : 'That page' }} is about one institution at a time. Choose it, and the page opens.</p>
        <div class="flex flex-wrap gap-2 mt-4">@forelse($choices as $choice)<form method="POST" action="{{ route('saas.context.set') }}">@csrf<input type="hidden" name="institution_id" value="{{ $choice->id }}"><button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-bank"></i> {{ $choice->name }}</button></form>@empty<p class="text-sm">No institution has this app.</p>@endforelse</div>
    </section>
    @endif

    <div x-data="appPages({{ $pages }})">
    <h2 class="text-lg font-semibold mt-8 mb-4 scroll-mt-24" x-ref="top">Your apps</h2>
    <div class="grid content-start sm:grid-cols-2 lg:grid-cols-3 gap-4" x-ref="tiles">
        @foreach($apps as $app)
            <section class="app-card" x-show="page === {{ intdiv($loop->index, $perPage) + 1 }}" @if($loop->index >= $perPage) style="display:none" @endif>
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
            <a href="{{ route('app.store.index') }}" class="app-card app-card-add" x-show="page === {{ $pages }}" @if($pages > 1) style="display:none" @endif>
                <span class="app-card-icon"><i class="ph ph-plus"></i></span>
                <span><b class="block font-semibold">App Store</b><span class="text-sm text-gray-600">Add or remove apps</span></span>
            </a>
        @endcan
    </div>
    @if($pages > 1)
        <nav class="app-pages" aria-label="Pages of apps">
            <button type="button" @click="go(page - 1)" :disabled="page === 1" aria-label="Previous page"><i class="ph ph-caret-left"></i></button>
            @foreach(range(1, $pages) as $number)
                <button type="button" @click="go({{ $number }})" :aria-current="page === {{ $number }} ? 'page' : null" aria-label="Page {{ $number }}">{{ $number }}</button>
            @endforeach
            <button type="button" @click="go(page + 1)" :disabled="page === {{ $pages }}" aria-label="Next page"><i class="ph ph-caret-right"></i></button>
        </nav>
    @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    function appPages(pages) {
        return {
            page: 1,
            go(page) {
                const wide = window.innerWidth >= 1024;
                // A shorter last page keeps the height, so the buttons stay under the pointer.
                this.$refs.tiles.style.minHeight = wide ? this.$refs.tiles.offsetHeight + 'px' : '';
                this.page = Math.min(Math.max(page, 1), pages);
                if (! wide) {
                    this.$nextTick(() => this.$refs.top.scrollIntoView({ behavior: 'smooth' }));
                }
            },
        };
    }
</script>
@endpush
