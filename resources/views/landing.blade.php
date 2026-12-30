<!DOCTYPE html>
<html translate="no" lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head><meta name="google" content="notranslate">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FedhaDesk: ERP for microfinance institutions</title>
    <meta name="description" content="Loans, savings, VICOBA, payroll, Bank of Tanzania returns and double-entry accounting in one system.">
    <meta name="theme-color" content="#122E2C">
    <meta property="og:title" content="FedhaDesk: follow a shilling through your institution">
    <meta property="og:description" content="Loans, savings, VICOBA, payroll, Bank of Tanzania returns and double-entry accounting in one system.">
    <meta property="og:image" content="{{ asset('images/site/desk.webp') }}">
    <link rel="canonical" href="{{ route('landing') }}">
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    {{-- The website is not part of the installed app: whoever comes here inside the app goes to the sign-in page. --}}
    <script>if (matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) { location.replace(@js(route('login', absolute: false))); } document.documentElement.classList.add('js');</script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css">
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/site.js'])
</head>
@php
    // One example, the same money in every scene. Debit and credit are written once because they are always equal.
    $scenes = [
        ['title' => 'A member saves', 'text' => 'The cashier takes 50,000 shillings. The balance of the member, the till and the ledger change in the same moment.', 'line' => ['Savings deposit', 'Cash in hand', 'Client savings', 50000]],
        ['title' => 'A group meets', 'text' => 'Shares, the social fund, fines and loans of a VICOBA are taken down during the meeting, person by person.', 'line' => ['Shares of the meeting', 'Cash in hand', 'Member shares', 120000]],
        ['title' => 'A trader borrows', 'text' => 'Application, checks, signatures and payout are one path. The money leaves, and the stall opens with stock.', 'line' => ['Loan paid out', 'Loans', 'Cash in hand', 150000]],
        ['title' => 'The money comes back', 'text' => 'Each payment is split into principal, interest, fees and penalty. Both sides of the scales always weigh the same.', 'line' => ['Loan repayment', 'Cash in hand', 'Loans and interest', 32000]],
        ['title' => 'The country is told', 'text' => 'The Bank of Tanzania returns, the late loans and every branch are read from the same books. Nothing is typed twice.', 'line' => null],
    ];
    $hours = [
        [480, 'The till opens', 'The cashier counts the cash and starts the day with a figure that somebody signed for.'],
        [570, 'A whole center pays', 'The officer collects from every group on one sheet, under a tree or in a hall.'],
        [660, 'Three people sign a loan', 'Loan officer, accountant and director each sign with their own signature. Nobody can sign for another.'],
        [795, 'A client looks at the phone', 'The balance and the next installment are on a page of their own, so there is no queue to ask.'],
        [940, 'A late client makes a promise', 'The promise goes into the case with its day and amount, and the case remembers if it was kept.'],
        [1020, 'The till closes', 'Counted cash is set against the books. A difference is written down the same evening.'],
        [1500, 'The office sleeps', 'Interest is counted, every loan gets its class, and new cases are ready for the morning.'],
    ];
@endphp
<body class="site">
    <a href="#who" class="site-skip">Skip the story</a>
    <header class="site-head" data-head>
        <div class="site-wrap">
            <a href="{{ route('landing') }}" class="site-name"><img src="/images/mark.svg" alt="" width="32" height="32"> FedhaDesk</a>
            <nav aria-label="Website">
                <a href="#who">Who it is for</a><a href="#day">A working day</a>@if($plans->isNotEmpty())<a href="#pricing">Pricing</a>@endif
            </nav>
            <a href="{{ route('login') }}" class="site-in">Sign in</a>
            <a href="{{ route('register') }}" class="site-button is-small">Try it free</a>
        </div>
    </header>

    <main>
        <section class="story" data-story data-at="0" style="--scenes:{{ count($scenes) + 1 }}" aria-label="Follow a shilling">
            <div class="story-stage">
                <canvas aria-hidden="true"></canvas>
                <div class="site-wrap story-words">
                    <div class="story-scenes">
                        <div class="story-scene is-first is-on" data-scene>
                            <h1>Follow a shilling through your institution.</h1>
                            <p>It is saved, lent, paid back and reported. FedhaDesk writes it in the books at every step.</p>
                            <div class="story-buttons">
                                <a href="{{ route('register') }}" class="site-button">Start your {{ $trialDays }}-day free trial</a>
                                <span class="story-hint"><i class="ph ph-arrow-down" aria-hidden="true"></i> Scroll to follow it</span>
                            </div>
                        </div>
                        @foreach($scenes as $scene)
                            <div class="story-scene" data-scene><h2>{{ $scene['title'] }}</h2><p>{{ $scene['text'] }}</p></div>
                        @endforeach
                    </div>
                    <div class="passbook">
                        <div class="passbook-top"><span>The books, by themselves</span><span>Example</span></div>
                        <ol>
                            @foreach($scenes as $i => $scene)
                                @if($line = $scene['line'])
                                    <li data-line="{{ $i + 1 }}" data-amount="{{ $line[3] }}"><span><strong>{{ $line[0] }}</strong><small>{{ $line[1] }} / {{ $line[2] }}</small></span><b>{{ number_format($line[3]) }}</b></li>
                                @endif
                            @endforeach
                        </ol>
                        <div class="passbook-sum"><span>Debit <b data-total>0</b></span><i class="ph ph-equals" aria-label="equals"></i><span>Credit <b data-total>0</b></span></div>
                    </div>
                </div>
            </div>
        </section>

        <section id="who" class="who" x-data="{ kind: 'company', kinds: @js($kinds) }">
            <div class="site-wrap">
                <h2 class="site-title">What do you run?</h2>
                <div class="who-kinds" role="group" aria-label="Kind of institution">
                    @foreach($kinds as $key => $kind)
                        <button type="button" @click="kind = '{{ $key }}'" :aria-pressed="kind === '{{ $key }}'" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $kind['name'] }}</button>
                    @endforeach
                </div>
                <p class="who-text" x-text="kinds[kind].text" aria-live="polite">{{ $kinds['company']['text'] }}</p>
                <ul class="who-apps">
                    @foreach($apps as $key => $app)
                        <li :class="kinds[kind].apps.includes('{{ $key }}') || 'is-off'" class="{{ in_array($key, $kinds['company']['apps'], true) ? '' : 'is-off' }}">
                            <i class="ph-fill {{ $app['icon'] }}" aria-hidden="true"></i><strong>{{ $app['name'] }}</strong><span>{{ $app['tagline'] }}</span>
                        </li>
                    @endforeach
                </ul>
                <p class="who-note">Bright apps are the usual ones for you. The people in your office see only what their role allows.</p>
            </div>
        </section>

        <section id="day" class="day" data-day>
            <div class="site-wrap day-in">
                <div class="day-sky">
                    <h2>One working day</h2>
                    <div class="day-arc" aria-hidden="true"><span class="day-sun" data-sun></span><span class="day-clock" data-clock>08:00</span></div>
                </div>
                <ol>
                    @foreach($hours as [$minute, $title, $text])
                        <li data-minute="{{ $minute }}"><time>{{ sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60) }}</time><h3>{{ $title }}</h3><p>{{ $text }}</p></li>
                    @endforeach
                </ol>
            </div>
        </section>

        <section class="desk">
            <div class="site-wrap">
                <h2 class="site-title">This is the desk</h2>
                <p class="site-lead">The figures you ask for every morning, on a computer in the office and on a phone in the field.</p>
                <div class="desk-screens" data-desk>
                    <img class="desk-wide" src="/images/site/desk.webp" width="1440" height="900" loading="lazy" alt="The dashboard of an institution, with its portfolio, savings and collections">
                    <img class="desk-phone" src="/images/site/phone.webp" width="390" height="800" loading="lazy" alt="The same dashboard on a phone">
                </div>
            </div>
        </section>

        @if($plans->isNotEmpty())
            <section id="pricing" class="price" x-data="{ yearly: false }">
                <div class="site-wrap">
                    <div class="price-top"><h2 class="site-title">Pricing</h2>
                        <div class="who-kinds" role="group" aria-label="How you pay"><button type="button" @click="yearly = false" :aria-pressed="! yearly" aria-pressed="true">Monthly</button><button type="button" @click="yearly = true" :aria-pressed="yearly" aria-pressed="false">Yearly</button></div>
                    </div>
                    <p class="site-lead">Everything is free for {{ $trialDays }} days, for up to 50 clients. No card is asked for.</p>
                    <div class="price-plans" style="--plans:{{ min(3, $plans->count()) }}">
                        @foreach($plans as $plan)
                            @php $monthly = (float) $plan->monthly_price; $less = $monthly * (1 - (float) $plan->annual_discount_pct / 100); @endphp
                            <div class="price-plan">
                                <h3>{{ $plan->name }}</h3>
                                <p class="price-sum"><b x-text="yearly ? '{{ number_format($less) }}' : '{{ number_format($monthly) }}'">{{ number_format($monthly) }}</b> TZS a month</p>
                                <p class="price-how" x-text="yearly ? '{{ number_format($less * 12) }} once a year' : 'Paid every month'">Paid every month</p>
                                <ul>
                                    @foreach(\App\Models\Plan::LIMITS as $key => $label)
                                        <li><strong>{{ $plan->limit($key) >= PHP_INT_MAX ? 'Unlimited' : number_format($plan->limit($key)) }}</strong> {{ strtolower($label) }}</li>
                                    @endforeach
                                </ul>
                                <details><summary>What is in it</summary><ul>
                                    @foreach(\App\Models\Plan::featureLabels() as $key => $label)
                                        @if($plan->isFeatureEnabled($key))<li>{{ $label }}</li>@endif
                                    @endforeach
                                </ul></details>
                                <a href="{{ route('register') }}" class="site-button">Start with {{ $plan->name }}</a>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @endif

        <section class="last">
            <img src="/images/mark.svg" alt="" width="640" height="640" loading="lazy">
            <div class="site-wrap">
                <h2>Put your first shilling in.</h2>
                <p>Register the institution, bring your clients from a file, and take the first payment today.</p>
                <a href="{{ route('register') }}" class="site-button">Start your free trial</a>
            </div>
        </section>
    </main>

    <footer class="site-foot">
        <div class="site-wrap">
            <span>© {{ date('Y') }} FedhaDesk</span>
            <nav aria-label="Legal"><a href="{{ route('privacy') }}">Privacy Policy</a><a href="{{ route('terms') }}">Terms of Service</a><a href="{{ route('login') }}">Sign in</a></nav>
        </div>
    </footer>
</body>
</html>
