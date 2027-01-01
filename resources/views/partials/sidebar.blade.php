@php
    $route = (string) Route::currentRouteName();
    // The entry whose name is the longest match owns the page, so loans.create lights up Loans.
    $activeEntry = collect($currentApp['entries'] ?? [])
        ->filter(fn ($item) => $route === $item['route'] || str_starts_with($route, Str::beforeLast($item['route'], '.index').'.'))
        ->sortByDesc(fn ($item) => $route === $item['route'] ? PHP_INT_MAX : strlen(Str::beforeLast($item['route'], '.index')))->first()
        ?? collect($currentApp['entries'] ?? [])->first(fn ($item) => Str::before($item['route'], '.') === Str::before($route, '.'));
@endphp
<aside class="sidebar" id="sidebar">
    <nav class="sidebar-nav" aria-label="Main">
        <div class="flex justify-end lg:hidden">
            <button type="button" class="modal-close" onclick="toggleSidebar(false)" aria-label="Close menu"><i class="ph ph-x"></i></button>
        </div>

        @unless($currentApp)
            <a href="{{ route('home') }}" class="sidebar-link"><i class="ph ph-squares-four"></i><span>All apps</span></a>
            <a href="{{ route('dashboard') }}" class="sidebar-link {{ $route === 'dashboard' ? 'active' : '' }}"><i class="ph ph-gauge"></i><span>Dashboard</span></a>
            <a href="{{ route('users.profile') }}" class="sidebar-link {{ $route === 'users.profile' ? 'active' : '' }}"><i class="ph ph-user"></i><span>My profile</span></a>
        @endunless

        @if($currentApp)
            <div class="flex items-center gap-2.5 px-3 py-2">
                <span class="app-mark app-mark-sm" style="--c:{{ $currentApp['color'] }}"><i class="ph-fill {{ $currentApp['icon'] }}"></i></span>
                <span class="font-semibold text-sm text-white">{{ $currentApp['name'] }}</span>
            </div>
            @foreach(collect($currentApp['entries'])->groupBy(fn ($item) => $item['section'] ?? '') as $section => $items)
                @if($section !== '')
                    <span class="sidebar-group-label">{{ $section }}</span>
                @endif
                @foreach($items as $item)
                    <a href="{{ route($item['route']) }}" class="sidebar-link {{ $item === $activeEntry ? 'active' : '' }}">
                        <i class="ph {{ $item['icon'] }}"></i><span>{{ $item['label'] }}</span>
                    </a>
                @endforeach
            @endforeach
        @endif

        @unless($currentApp)
            <div class="mt-5 pt-4 border-t border-white/10">
                <span class="sidebar-group-label !pt-0">Apps</span>
                <div class="grid grid-cols-3 gap-2 px-1">
                    @foreach($apps as $app)
                        <a href="{{ $app['url'] }}" class="app-tile app-tile-sm"><span class="app-mark app-mark-sm" style="--c:{{ $app['color'] }}"><i class="ph-fill {{ $app['icon'] }}"></i></span>{{ $app['short'] ?? $app['name'] }}</a>
                    @endforeach
                </div>
            </div>
        @endunless
    </nav>
    <a href="{{ route('users.profile') }}" class="sidebar-user">
        <span class="header-user-avatar">@if($face = auth()->user()?->photoUrl())<img src="{{ $face }}" alt="">@else{{ \App\Support\Person::letter(auth()->user()?->name ?? 'U') }}@endif</span>
        <span class="min-w-0">
            <strong>{{ auth()->user()?->name }}</strong>
            <small>{{ $tenant?->name ?? 'Platform-wide' }}</small>
        </span>
    </a>
    {{-- The menu stands where it was left, and the open page is always in sight. It runs before the page is painted, and after the name below, which takes some of the height. --}}
    <script>
        (function () {
            const nav = document.querySelector('.sidebar-nav');
            const key = 'menu-place-{{ $currentApp['slug'] ?? $currentApp['name'] ?? 'home' }}';
            try { nav.scrollTop = Number(sessionStorage.getItem(key)) || 0; } catch {}
            const open = nav.querySelector('.sidebar-link.active');
            if (open) {
                const top = open.getBoundingClientRect().top - nav.getBoundingClientRect().top;
                if (top < 40 || top + open.offsetHeight > nav.clientHeight - 24) { nav.scrollTop += top - (nav.clientHeight - open.offsetHeight) / 2; }
            }
            window.addEventListener('pagehide', () => { try { sessionStorage.setItem(key, nav.scrollTop); } catch {} });
        })();
    </script>
</aside>
