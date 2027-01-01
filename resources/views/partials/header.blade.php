<header class="header">
    <div class="header-left {{ View::hasSection('launcher') ? '' : 'lg:w-[240px]' }} shrink-0">
        @unless(View::hasSection('launcher'))
            <button type="button" class="header-icon-btn lg:hidden" onclick="toggleSidebar(true)" aria-label="Open menu">
                <i class="ph ph-list"></i>
            </button>
        @endunless
        <a href="{{ route('home') }}" class="header-brand">
            <img src="/images/mark.svg" alt="" width="34" height="34">
            <span class="hidden sm:block">FedhaDesk<small>{{ auth()->user()?->isSuperAdmin() ? 'Platform' : ($tenant?->isInsurer() ? 'Insurance ERP' : 'Microfinance ERP') }}</small></span>
        </a>
    </div>

    <time class="header-clock" datetime="{{ now()->toIso8601String() }}"
          x-data="{
              now: new Date(),
              part(options) { return new Intl.DateTimeFormat('en-GB', { timeZone: '{{ config('app.timezone') }}', ...options }).format(this.now) },
          }"
          x-init="setInterval(() => now = new Date(), 1000)">
        <span><i class="ph ph-calendar-blank"></i><b x-text="part({ weekday: 'short' }) + ', ' + part({ day: '2-digit', month: 'short', year: 'numeric' })">{{ now()->format('D, d M Y') }}</b></span>
        <span><i class="ph ph-clock"></i><b x-text="part({ hour: '2-digit', minute: '2-digit' })">{{ now()->format('H:i') }}</b></span>
    </time>

    @if(auth()->user()?->isSuperAdmin())
    <form method="GET" action="{{ route('saas.institutions') }}" class="header-search max-sm:hidden" role="search"><input type="search" name="search" placeholder="Search institutions by name or code" aria-label="Search institutions"><button type="submit" aria-label="Search"><i class="ph ph-caret-right text-xs"></i></button></form>
    @elseif(! $tenant || isset($apps[$tenant->isInsurer() ? 'insurer' : 'mfi']))
    <form method="GET" action="{{ $tenant?->isInsurer() ? route('ins.policies.index') : route('clients.index') }}" class="header-search max-sm:hidden" role="search">
        @if($tenant?->isInsurer())
            <input type="hidden" name="status" value="all">
            <input type="search" name="search" placeholder="Search policies by number, customer or vehicle" aria-label="Search policies">
        @else
            <input type="search" name="search" placeholder="Search borrowers by name, phone or number" aria-label="Search borrowers">
        @endif
        <button type="submit" aria-label="Search"><i class="ph ph-caret-right text-xs"></i></button>
    </form>
    @endif

    <div class="header-right">
        <a href="{{ route('home') }}" class="header-icon-btn header-icon-sky" title="All apps" aria-label="All apps"><i class="ph ph-squares-four"></i></a>
        <button type="button" class="header-icon-btn header-icon-install max-md:hidden!" data-install hidden title="Install FedhaDesk on this computer" aria-label="Install FedhaDesk on this computer"><i class="ph ph-download-simple"></i></button>
        @include('partials.alerts-bell')
        @can('settings.manage')
            <a href="{{ route('settings.index') }}" class="header-icon-btn max-md:hidden" title="Settings" aria-label="Settings"><i class="ph ph-gear-six"></i></a>
        @endcan
        @if($tenant)
            <span class="hidden xl:block text-sm mr-1" >{{ $tenant->name }}</span>
        @endif

        <div class="relative" x-data="{ open: false }">
            <button type="button" class="header-user" @click="open = !open" aria-label="Account menu">
                <span class="header-user-avatar">@if($face = auth()->user()?->photoUrl())<img src="{{ $face }}" alt="">@else{{ \App\Support\Person::letter(auth()->user()?->name ?? 'U') }}@endif</span>
                <span class="header-user-name">{{ auth()->user()?->name }}</span>
                <i class="ph ph-caret-down text-[10px]"></i>
            </button>
            <div class="user-dropdown" x-show="open" @click.outside="open = false" x-cloak>
                <a href="{{ route('users.profile') }}" class="user-dropdown-item"><i class="ph ph-user"></i> Profile &amp; password</a>
                @can('billing.manage')
                    <a href="{{ route('billing.index') }}" class="user-dropdown-item"><i class="ph ph-receipt"></i> Plan &amp; Billing</a>
                @endcan
                <button type="button" class="user-dropdown-item max-md:hidden!" data-install hidden><i class="ph ph-download-simple"></i> Install the app</button>
                <div class="border-t border-gray-100 my-1"></div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="user-dropdown-item logout"><i class="ph ph-sign-out"></i> Log out</button>
                </form>
            </div>
        </div>
    </div>
</header>
