<!DOCTYPE html>
<html translate="no" lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head><meta name="google" content="notranslate">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FedhaDesk: ERP for microfinance institutions</title>
    <meta name="description" content="Loans, savings, VICOBA, payroll, Bank of Tanzania returns and double-entry accounting in one system.">
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    {{-- The website is not part of the installed app: whoever comes here inside the app goes to the sign-in page. --}}
    <script>if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) { location.replace(@js(route('login', absolute: false))); }</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php $trialDays = config('saas.trial_days'); @endphp
<body class="!bg-white">
    <header class="sticky top-0 z-50 bg-[#2F5D5B] text-white">
        <div class="max-w-6xl mx-auto px-5 h-16 flex items-center justify-between gap-4">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5 text-lg font-semibold">
                <img src="/images/mark.svg" alt="" width="30" height="30"> FedhaDesk
            </a>
            <nav class="flex items-center gap-6 text-sm font-medium">
                <a href="#apps" class="hidden md:inline hover:underline underline-offset-4">Apps</a>
                <a href="#accounting" class="hidden md:inline hover:underline underline-offset-4">Accounting</a>
                @if($plans->isNotEmpty())
                    <a href="#pricing" class="hidden md:inline hover:underline underline-offset-4">Pricing</a>
                @endif
                <a href="{{ route('login') }}" class="kade-btn text-[#4E5186]">Sign in</a>
            </nav>
        </div>
    </header>

    <main>
        <section class="bg-[#2F5D5B] text-white">
            <div class="max-w-6xl mx-auto px-5 pt-14 lg:pt-20">
                <h1 class="text-4xl lg:text-5xl font-semibold tracking-tight leading-[1.1] max-w-3xl text-balance">Run your whole microfinance institution from one system</h1>
                <p class="mt-5 text-lg text-[#D3E3E1] max-w-2xl">Lending, savings, VICOBA groups, payroll and Bank of Tanzania returns share the same clients and the same ledger, so the books are always up to date.</p>
                <div class="flex flex-wrap items-center gap-3 mt-8">
                    <a href="{{ route('register') }}" class="kade-btn !px-5 !py-2.5 text-[#4E5186]">Start your {{ $trialDays }}-day free trial</a>
                    <a href="#apps" class="kade-btn !px-5 !py-2.5 !bg-transparent !border-white/40 text-white hover:!bg-white/10">See the apps</a>
                </div>
                <img src="/images/app-dashboard.webp" alt="The FedhaDesk dashboard with portfolio, savings and collections" width="1440" height="900"
                    class="mt-12 w-full aspect-[16/9] object-cover object-top rounded-t-xl shadow-2xl">
            </div>
        </section>

        <section id="apps" class="max-w-6xl mx-auto px-5 py-20 scroll-mt-16">
            <h2 class="text-3xl font-semibold tracking-tight">Install the apps you need</h2>
            <p class="mt-3 text-gray-600 max-w-2xl">Start with lending and add the rest when you are ready. Each person sees only the apps their role allows.</p>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-8 gap-y-9 mt-10">
                @foreach($apps as $app)
                    <div class="flex gap-4">
                        <span class="app-mark app-mark-md" style="--c:{{ $app['color'] }}"><i class="ph-fill {{ $app['icon'] }}" aria-hidden="true"></i></span>
                        <div>
                            <h3 class="font-semibold">{{ $app['name'] }}</h3>
                            <p class="mt-1 text-sm text-gray-600">{{ $app['tagline'] }}</p>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>

        <section id="accounting" class="bg-[#F1F2F7] scroll-mt-16">
            <div class="max-w-6xl mx-auto px-5 py-20 grid lg:grid-cols-2 gap-12 items-center">
                <div>
                    <h2 class="text-3xl font-semibold tracking-tight text-balance">The cashier takes a repayment. The books are done.</h2>
                    <p class="mt-4 text-gray-600">Each repayment is split into principal, interest, fees and penalty and posted as a balanced journal. Disbursements, savings, deposits, salaries and VICOBA meetings work the same way.</p>
                    <ul class="mt-6 space-y-2.5">
                        @foreach(['Trial balance, income statement, balance sheet and cash flow', 'Loan loss provisions by days in arrears', 'Accounting periods you can close', 'An audit trail of who did what'] as $point)
                            <li class="flex gap-3"><i class="ph ph-check text-[#5F6299] mt-1 text-sm" aria-hidden="true"></i>{{ $point }}</li>
                        @endforeach
                    </ul>
                </div>
                <div class="card overflow-x-auto">
                    <div class="card-header"><h3>Loan repayment, TZS 230,000</h3><span class="text-sm text-gray-500">Example</span></div>
                    <table class="kade-table">
                        <thead><tr><th>Account</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead>
                        <tbody>
                            <tr><td>1000 Cash in Hand</td><td class="text-right">230,000</td><td></td></tr>
                            <tr><td>1500 Loans to clients</td><td></td><td class="text-right">200,000</td></tr>
                            <tr><td>4000 Interest income</td><td></td><td class="text-right">27,000</td></tr>
                            <tr><td>4100 Penalty income</td><td></td><td class="text-right">3,000</td></tr>
                            <tr class="font-semibold"><td>Total</td><td class="text-right">230,000</td><td class="text-right">230,000</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </section>

        @if($plans->isNotEmpty())
            <section id="pricing" class="max-w-6xl mx-auto px-5 py-20 scroll-mt-16">
                <h2 class="text-3xl font-semibold tracking-tight">Pricing</h2>
                <p class="mt-3 text-gray-600">Try everything free for {{ $trialDays }} days. Pay monthly, or yearly for less.</p>
                <div class="grid {{ $plans->count() === 2 ? 'md:grid-cols-2' : 'md:grid-cols-3' }} gap-5 mt-10">
                    @foreach($plans as $plan)
                        <div class="card p-6 flex flex-col">
                            <h3 class="font-semibold">{{ $plan->name }}</h3>
                            <p class="mt-3"><span class="text-3xl font-semibold">{{ number_format($plan->monthly_price) }}</span> <span class="text-gray-500">TZS a month</span></p>
                            @if($plan->annual_discount_pct > 0)
                                <p class="text-sm text-gray-500 mt-1">{{ (float) $plan->annual_discount_pct }}% less when paid yearly</p>
                            @endif
                            <ul class="mt-6 space-y-2 text-sm flex-1">
                                @foreach(\App\Models\Plan::LIMITS as $key => $label)
                                    <li><strong>{{ $plan->limit($key) >= PHP_INT_MAX ? 'Unlimited' : number_format($plan->limit($key)) }}</strong> {{ strtolower($label) }}</li>
                                @endforeach
                                @foreach(\App\Models\Plan::featureLabels() as $key => $label)
                                    @if($plan->isFeatureEnabled($key))
                                        <li class="flex gap-2.5"><i class="ph ph-check text-[#5F6299] text-xs mt-1" aria-hidden="true"></i>{{ $label }}</li>
                                    @endif
                                @endforeach
                            </ul>
                            <a href="{{ route('register') }}" class="kade-btn kade-btn-primary mt-7">Start free trial</a>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif
    </main>

    <footer class="bg-[#1B3A39] text-[#B5D0CD] text-sm">
        <div class="max-w-6xl mx-auto px-5 py-8 flex flex-wrap items-center justify-between gap-4">
            <span>© {{ date('Y') }} FedhaDesk</span>
            <span class="flex gap-6">
                <a href="{{ route('privacy') }}" class="hover:text-white">Privacy Policy</a>
                <a href="{{ route('terms') }}" class="hover:text-white">Terms of Service</a>
            </span>
        </div>
    </footer>
</body>
</html>
