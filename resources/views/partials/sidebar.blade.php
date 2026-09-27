<aside class="sidebar" id="sidebar">
    <!-- Logo -->
    <div class="sidebar-logo">
        <div class="flex items-center gap-3">
            <div class="logo-icon">
                <img src="/images/icon_gold.svg" alt="" class="kf-brand-icon" width="30" height="30">
            </div>
            <div>
                <div class="logo-text"><span class="kf-logo-a">KADE</span><span class="kf-logo-b">Finance</span></div>
                <div class="logo-subtitle">Microfinance Platform</div>
            </div>
        </div>
        <button class="toggle-btn lg:hidden" style="color: white;" onclick="toggleSidebar(false)">
            <i class="fas fa-times"></i>
        </button>
    </div>

    <!-- Nav -->
    <nav class="sidebar-nav">
        @php
            $route = request()->route() ? request()->route()->getName() : '';
            $isActive = fn($routes) => collect($routes)->contains(fn($r) => $r === $route || str_starts_with($route, $r . '.'));

            // Visibility: only the modules each user genuinely needs.
            $u        = Auth::user();
            $isSuper  = $u && ($u->hasRole('super_admin') || $u->account_type === 'Super');
            $isGrant  = $u && $u->isAdministrator();            // Director / Admin / super_admin
            $isOfficer = $u && $u->hasRole('loan_officer');
            $isCash   = $u && $u->hasRole('cashier');
            $isAcct   = $u && $u->hasRole('accountant');
            $always   = fn() => true;
            $grantOnly = fn() => $isGrant;
            $officer   = fn() => $isGrant || $isOfficer;
            $lending   = fn() => $isGrant || $isOfficer || $isCash;
            $finance   = fn() => $isGrant || $isAcct;

            // App Store module gating: visible when the relevant app is installed.
            // HQ (super admin) is gated by the institution it is currently browsing
            // (hq_tenant_id); with no context everything is shown platform-wide.
            $appOn = function (string $key) use ($u) {
                $inst = $u?->institution;
                if (! $inst && session('hq_tenant_id')) {
                    $inst = \App\Models\Institution::find(session('hq_tenant_id'));
                }
                return $inst ? $inst->appInstalled($key) : true;
            };

            $nav = [
                'MAIN' => ['show' => $always, 'items' => [
                    ['Dashboard', 'fa-chart-pie', 'dashboard', $always],
                    ['App Store', 'fa-store', 'app.store.index', $grantOnly],
                    ['Plan & Billing', 'fa-receipt', 'billing.index', $grantOnly],
                ]],
                'BORROWERS' => ['show' => $always, 'items' => [
                    ['Borrowers', 'fa-users', 'clients.index', $always],
                    ['Teams', 'fa-layer-group', 'clients.groups', $officer],
                    ['Guarantors', 'fa-handshake', 'clients.guarantors', $officer],
                ]],
                'LENDING' => ['show' => $lending, 'items' => [
                    ['Loans', 'fa-hand-holding-usd', 'loans.index', $lending],
                    ['Savings', 'fa-piggy-bank', 'savings.index', $lending],
                ]],
                'ACCOUNTING' => ['show' => fn() => $finance() && $appOn('accounting'), 'items' => [
                    ['Chart of Accounts', 'fa-list', 'accounting.coa', $finance],
                ]],
                'PAYROLL' => ['show' => fn() => $finance() && $appOn('payroll'), 'items' => [
                    ['Payroll', 'fa-money-check-alt', 'payroll.index', $finance],
                ]],
                'COMPLIANCE' => ['show' => fn() => $finance() && $appOn('compliance'), 'items' => [
                    ['Compliance', 'fa-gavel', 'compliance.index', $finance],
                ]],
                'CREDIT' => ['show' => fn() => $officer() && $appOn('credit'), 'items' => [
                    ['Credit Profile', 'fa-brain', 'credit.index', $officer],
                ]],
                'VICOBA' => ['show' => fn() => $grantOnly() && $appOn('vicoba'), 'items' => [
                    ['VICOBA Groups', 'fa-people-roof', 'vicoba.index', $isGrant, [], ['vicoba']],
                ]],
                'REPORTS' => ['show' => fn() => $always() && $appOn('reports'), 'items' => [
                    ['Portfolio', 'fa-briefcase', 'reports.portfolio', $always],
                    ['PAR Report', 'fa-chart-pie', 'reports.par', $always],
                    ['PAR Aging', 'fa-hourglass-half', 'reports.par_aging', $always],
                    ['Collections', 'fa-hand-holding-usd', 'reports.collections', $always],
                    ['Client Survival', 'fa-users', 'reports.client_survival', $always],
                    ['Operations', 'fa-tachometer-alt', 'reports.operations', $always],
                    ['Portfolio Trend', 'fa-chart-line', 'reports.portfolio_trend', $always],
                    ['Loan Product Performance', 'fa-ranking-star', 'reports.loan_product_performance', $always],
                ]],
                'ADMIN' => ['show' => $grantOnly, 'items' => [
                    ['Users', 'fa-user-cog', 'users.index', $isGrant],
                    ['Branches', 'fa-building', 'admin.branches', $isGrant],
                    ['Institutions', 'fa-university', 'admin.institutions', $isGrant],
                    ['Settings', 'fa-wrench', 'settings.index', $isGrant],
                    ['Audit & Logs', 'fa-clipboard-list', 'admin.audit', $isGrant],
                ]],
            ];
        @endphp

        @foreach($nav as $groupLabel => $group)
            @if(($group['show'])())
                <button type="button" class="sidebar-group-label">
                    <span>{{ $groupLabel }}</span><span class="chevron"><i class="fas fa-chevron-down"></i></span>
                </button>
                <div class="sidebar-group-items">
                    @foreach($group['items'] as $item)
                        @php $showItem = is_callable($item[3]) ? $item[3] : fn() => (bool) $item[3]; @endphp
                        @if(($showItem)())
                            @php
                                $itemUrl = is_callable($item[2]) ? $item[2]() : route($item[2], $item[4] ?? []);
                                $activeFor = is_callable($item[2]) ? ($item[4] ?? []) : (is_array($item[5] ?? null) ? $item[5] : [$item[2]]);
                            @endphp
                            <a href="{{ $itemUrl }}" class="sidebar-link {{ $isActive($activeFor) ? 'active' : '' }}">
                                <i class="fas {{ $item[1] }}"></i>
                                <span>{{ $item[0] }}</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif
        @endforeach

        {{-- SaaS Console (platform owner only) --}}
        @if($isSuper)
            <div class="sidebar-group-label">
                <span>SAAS</span><span class="chevron"><i class="fas fa-chevron-down"></i></span>
            </div>
            <div class="sidebar-group-items">
                <a href="{{ route('saas.dashboard') }}" class="sidebar-link {{ $isActive(['saas.dashboard']) ? 'active' : '' }}">
                    <i class="fas fa-cloud w-5 text-center"></i>
                    <span>Console</span>
                </a>
                <a href="{{ route('saas.institutions') }}" class="sidebar-link {{ $isActive(['saas.institutions', 'saas.institution']) ? 'active' : '' }}">
                    <i class="fas fa-university w-5 text-center"></i>
                    <span>Institutions</span>
                </a>
                <a href="{{ route('saas.plans') }}" class="sidebar-link {{ $isActive(['saas.plans']) ? 'active' : '' }}">
                    <i class="fas fa-tags w-5 text-center"></i>
                    <span>Plans & Pricing</span>
                </a>
                <a href="{{ route('saas.apps') }}" class="sidebar-link {{ $isActive(['saas.apps']) ? 'active' : '' }}">
                    <i class="fas fa-store w-5 text-center"></i>
                    <span>App Catalogue</span>
                </a>
                <a href="{{ route('saas.payments') }}" class="sidebar-link {{ $isActive(['saas.payments']) ? 'active' : '' }}">
                    <i class="fas fa-credit-card w-5 text-center"></i>
                    <span>Payments</span>
                </a>
            </div>
        @endif
    </nav>

    <!-- Bottom -->
    <div class="sidebar-bottom">
        <div class="sidebar-user">
            <div class="user-avatar">
                {{ Str::upper(mb_substr(auth()->user()?->name ?? 'U', 0, 1)) }}
            </div>
            <div class="user-details">
                <p>{{ auth()->user()?->name ?? 'Guest' }}</p>
                <p>{{ auth()->user()?->account_type ?? '' }}</p>
            </div>
        </div>
        <a href="{{ route('logout') }}" class="sidebar-link" onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
            <i class="fas fa-sign-out-alt"></i>
            <span>Logout</span>
        </a>
        <form id="logout-form" action="{{ route('logout') }}" method="POST" class="hidden">
            @csrf
        </form>
    </div>
</aside>