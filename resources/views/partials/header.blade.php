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

    @include('partials.header-search')

    <div class="header-right">
        <button type="button" class="header-link xl:hidden" data-open-search aria-controls="headerSearch" aria-expanded="false" title="Search" aria-label="Search"><span class="header-icon-btn header-icon-plain"><i class="ph ph-magnifying-glass"></i></span></button>
        <a href="{{ route('home') }}" class="header-link" title="Apps" aria-label="Apps"><span class="header-icon-btn header-icon-sky"><i class="ph ph-squares-four"></i></span></a>
        <button type="button" class="header-link max-md:hidden!" data-install hidden title="Install FedhaDesk on this computer" aria-label="Install FedhaDesk on this computer"><span class="header-icon-btn header-icon-install"><i class="ph ph-download-simple"></i></span></button>
        @include('partials.alerts-bell')
        @if($tenant || auth()->user()?->isSuperAdmin())@include('partials.support-bell')@endif
        @can('settings.manage')
            <a href="{{ route('settings.index') }}" class="header-link max-md:hidden" title="Settings" aria-label="Settings"><span class="header-icon-btn"><i class="ph ph-gear-six"></i></span></a>
        @endcan
        @if(auth()->user() instanceof \App\Models\SupportVisitor)
            @include('partials.support-visit')
        @else
        @if($tenant)
            <span class="hidden min-[1700px]:block text-sm mr-1">{{ $tenant->name }}</span>
        @endif
        <div class="relative" x-data="{ open: false }">
            <button type="button" class="header-user" @click="open = !open" aria-label="Account menu">
                <span class="header-user-avatar">@if($face = auth()->user()?->photoUrl())<img src="{{ $face }}" alt="">@else{{ \App\Support\Person::letter(auth()->user()?->name ?? 'U') }}@endif</span>
                <span class="header-user-name">{{ auth()->user()?->name }}</span>
                <i class="ph ph-caret-down text-[10px]"></i>
            </button>
            <div class="user-dropdown" x-show="open" @click.outside="open = false" x-cloak>
                <a href="{{ route('users.profile') }}" class="user-dropdown-item"><i class="ph ph-user"></i> Profile &amp; password</a>
                @if($tenant)<a href="{{ route('support.index') }}" class="user-dropdown-item"><i class="ph ph-lifebuoy"></i> FedhaDesk Support</a>@endif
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
        @endif
    </div>
</header>
