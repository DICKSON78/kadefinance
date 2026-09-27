<header class="header">
    <div class="header-left">
        <button class="toggle-btn" onclick="toggleSidebar(true)">
            <i class="fas fa-bars"></i>
        </button>
        <div class="header-date">
            <i class="fas fa-calendar-alt"></i>
            <span>{{ \Carbon\Carbon::now()->format('l, d M Y') }}</span>
            <span class="separator"></span>
            <i class="fas fa-clock"></i>
            <span class="header-time">{{ \Carbon\Carbon::now()->format('H:i') }}</span>
        </div>
    </div>

    <div class="header-right">
        @php
            $isHq = auth()->user() && (auth()->user()->hasRole('super_admin') || auth()->user()->account_type === 'Super');
        @endphp
        @if($isHq)
            @php
                $hqContext = session('hq_tenant_id');
                $hqInstitution = $hqContext ? \App\Models\Institution::find($hqContext) : null;
                $hqInstitutions = \App\Models\Institution::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']);
            @endphp
            <div class="hq-context" x-data="{ open: false }">
                <div class="hq-context-label" @click="open = !open">
                    <i class="fas fa-building-columns"></i>
                    <span class="hq-context-tenant">
                        {{ $hqInstitution ? $hqInstitution->name : 'Platform-wide' }}
                    </span>
                    <i class="fas fa-chevron-down hq-context-chevron"></i>
                </div>
                <div class="hq-context-dropdown" x-show="open" @click.outside="open = false" x-cloak>
                    <div class="hq-context-dropdown-header">
                        <h3>HQ Browsing Context</h3>
                        <p class="text-xs text-gray-500">Pick a tenant to operate its modules.</p>
                    </div>
                    <form method="POST" action="{{ route('saas.context.set') }}" class="hq-context-form">
                        @csrf
                        <select name="institution_id" class="hq-context-select">
                            <option value="" disabled {{ $hqInstitution ? '' : 'selected' }}>— Platform-wide —</option>
                            @foreach($hqInstitutions as $inst)
                                <option value="{{ $inst->id }}" {{ $hqInstitution?->id === $inst->id ? 'selected' : '' }}>{{ $inst->name }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="fas fa-crosshairs"></i> Browse this tenant</button>
                    </form>
                    @if($hqInstitution)
                        <form method="POST" action="{{ route('saas.context.clear') }}" class="hq-context-form">
                            @csrf
                            <button type="submit" class="kade-btn kade-btn-outline w-full"><i class="fas fa-ban"></i> Back to platform-wide</button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
        <!-- Notifications -->
        <div class="relative" x-data="{ open: false }">
            <button class="notification-btn" @click="open = !open">
                <i class="fas fa-bell"></i>
                @if(isset($notificationCount) && $notificationCount > 0)
                    <span class="notification-badge">{{ $notificationCount }}</span>
                @endif
            </button>
            <div class="notification-dropdown" x-show="open" @click.outside="open = false" x-cloak>
                <div class="notification-dropdown-header">
                    <h3><i class="fas fa-bell mr-2"></i> Notifications</h3>
                </div>
                <div class="notification-dropdown-body">
                    <div class="notification-empty">
                        <i class="fas fa-smile-wink text-2xl mb-2 text-gray-300"></i>
                        <p class="text-sm">No new notifications</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- User dropdown -->
        <div class="relative" x-data="{ open: false }">
            <div class="header-user" @click="open = !open">
                <div class="header-user-avatar">
                    {{ Str::upper(mb_substr(auth()->user()?->name ?? 'U', 0, 1)) }}
                </div>
                <span class="header-user-name">{{ auth()->user()?->name }}</span>
                <i class="fas fa-chevron-down header-user-chevron"></i>
            </div>
            <div class="user-dropdown" x-show="open" @click.outside="open = false" x-cloak>
                <a href="{{ route('dashboard') }}" class="user-dropdown-item">
                    <i class="fas fa-home"></i> Dashboard
                </a>
                <a href="{{ route('users.profile') }}" class="user-dropdown-item">
                    <i class="fas fa-user"></i> My Profile
                </a>
                <a href="{{ route('users.profile') }}" class="user-dropdown-item">
                    <i class="fas fa-key"></i> Change Password
                </a>
                <div class="border-t border-gray-100 my-1"></div>
                <form action="{{ route('logout') }}" method="POST">
                    @csrf
                    <button type="submit" class="user-dropdown-item logout">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </button>
                </form>
            </div>
        </div>
    </div>
</header>