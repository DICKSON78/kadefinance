<!DOCTYPE html>
<html translate="no" lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">
    @vite(['resources/css/app.css', 'resources/js/app.js', 'resources/js/site.js'])
</head>
@php
    // One example, the same money in every scene. Debit and credit are written once because they are always equal.
    $scenes = [
        ['title' => 'A member saves', 'icon' => 'ph-piggy-bank', 'picture' => 'grain', 'text' => 'The cashier takes 50,000 shillings. The balance of the member, the till and the ledger change in the same moment.', 'line' => ['Savings deposit', 'Cash in hand', 'Client savings', 50000]],
        ['title' => 'A group meets', 'icon' => 'ph-users-three', 'picture' => 'meeting', 'text' => 'Shares, the social fund, fines and loans of a VICOBA are taken down during the meeting, person by person.', 'line' => ['Shares of the meeting', 'Cash in hand', 'Member shares', 120000]],
        ['title' => 'A trader borrows', 'icon' => 'ph-storefront', 'picture' => 'stall', 'text' => 'Application, checks, signatures and payout are one path. The money leaves, and the stall opens with stock.', 'line' => ['Loan paid out', 'Loans', 'Cash in hand', 150000]],
        ['title' => 'The money comes back', 'icon' => 'ph-scales', 'picture' => 'landing', 'text' => 'Each payment is split into principal, interest, fees and penalty. Debit and credit always come out equal.', 'line' => ['Loan repayment', 'Cash in hand', 'Loans and interest', 32000]],
        ['title' => 'The country is told', 'icon' => 'ph-map-trifold', 'picture' => 'plough', 'text' => 'The Bank of Tanzania returns, the late loans and every branch are read from the same books. Nothing is typed twice.', 'line' => null],
    ];
    $reel = [
        [['cloth', 'Kanga and kitenge, Tengeru'], ['canoes', 'Leaving for work'], ['melons', 'Market day, Tukuyu'], ['tomatoes', 'Tomatoes, Kigoma'], ['arusha', 'By the market, Arusha'], ['sail', 'Landing the catch'], ['honey', 'Honey, big bees and small']],
        [['beached', 'Low tide, Zanzibar'], ['iringa', 'Iringa market'], ['sandals', 'A sandal shop'], ['karatu', 'The path home, Karatu'], ['aerial', 'Out on the Indian Ocean'], ['fishmarket', 'Cleaning the fish'], ['sacks', 'Two bags at once']],
    ];
    $faces = ['company' => ['street', 'ph-bank'], 'saccos' => ['canoes', 'ph-handshake'], 'vicoba' => ['bananas', 'ph-users-four'], 'insurer' => ['dhow', 'ph-umbrella']];
    $hours = [
        [480, 'ph-cash-register', 'The till opens', 'The cashier counts the cash and starts the day with a figure that somebody signed for.', 'bridge'],
        [570, 'ph-users-four', 'A whole center pays', 'The officer collects from every group on one sheet, under a tree or in a hall.', 'meeting-small'],
        [660, 'ph-signature', 'Three people sign a loan', 'Loan officer, accountant and director each sign with their own signature. Nobody can sign for another.', 'signs'],
        [795, 'ph-device-mobile', 'A client looks at the phone', 'The balance and the next installment are on a page of their own, so there is no queue to ask.', 'bucket'],
        [940, 'ph-handshake', 'A late client makes a promise', 'The promise goes into the case with its day and amount, and the case remembers if it was kept.', 'arusha'],
        [1020, 'ph-lock-key', 'The till closes', 'Counted cash is set against the books. A difference is written down the same evening.', 'nets'],
        [1500, 'ph-moon-stars', 'The office sleeps', 'Interest is counted, every loan gets its class, and new cases are ready for the morning.', 'night'],
    ];
    $screens = [
        ['screen-dashboard', 'ph-squares-four', 'The morning in one look', 'What is lent, what came in, and how much of it is late.', [['ph-chart-bar', 'Money lent'], ['ph-chart-line-up', 'Money collected'], ['ph-warning-circle', 'Portfolio at risk']]],
        ['screen-loan', 'ph-money', 'A loan, from one page', 'Terms, schedule, payments, papers, guarantors and collateral of one client.', [['ph-calendar-dots', 'Schedule'], ['ph-file-text', 'Agreement'], ['ph-shield-check', 'Collateral']]],
        ['screen-vicoba', 'ph-users-four', 'Every group of the village', 'Shares, member loans and the social fund, up to the day of the share-out.', [['ph-coins', 'Shares'], ['ph-first-aid-kit', 'Social fund'], ['ph-chart-pie-slice', 'Share-out']]],
        ['screen-trial', 'ph-scales', 'Books that balance', 'Each payment posts itself. The trial balance shows it, account by account.', [['ph-list-bullets', 'Chart of accounts'], ['ph-notebook', 'Journal'], ['ph-bank', 'Bank reconciliation']]],
        ['screen-crm', 'ph-chat-circle-dots', 'The people behind the loans', 'New leads, tasks, visits and targets for each officer.', [['ph-target', 'Targets'], ['ph-megaphone', 'Campaigns'], ['ph-star', 'Surveys']]],
        ['screen-classes', 'ph-bank', 'Ready for the regulator', 'Loans fall into their class by days late, and the provision is worked out for each.', [['ph-stack', 'Five classes'], ['ph-calculator', 'Provision'], ['ph-file-pdf', 'BOT PDF']]],
    ];
    $functions = collect($apps)->flatMap(fn ($app) => collect($app['menu'])->reject(fn ($item) => $item['label'] === 'Overview'));
    $rows = $functions->unique('label')->values()->split(4);
@endphp
<body class="site" id="top">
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
        <span class="site-read" data-read aria-hidden="true"></span>
    </header>

    <main>
        <section class="story" data-story data-at="0" style="--scenes:{{ count($scenes) + 1 }}" aria-label="Follow a shilling">
            <div class="story-stage">
                <div class="film is-first" data-film>
                    <video muted loop playsinline preload="none" poster="/images/site/film.webp" data-large="/images/site/film.mp4" data-small="/images/site/film-small.mp4" aria-hidden="true" tabindex="-1"></video>
                </div>
                @foreach($scenes as $scene)
                    <div class="film" data-film><img data-src="/images/site/{{ $scene['picture'] }}.webp" data-src-small="/images/site/{{ $scene['picture'] }}-small.webp" alt=""></div>
                @endforeach
                <span class="film-rim" data-rim aria-hidden="true"></span>
                <div class="board board-first is-on" data-marks>
                    <div class="piece-screen"><div aria-hidden="true"><i></i><i></i><i></i></div><img src="/images/site/desk.webp" width="1440" height="900" alt="The dashboard of a sample institution"></div>
                    <img class="piece-phone" src="/images/site/phone.webp" width="390" height="800" alt="The same dashboard on a phone">
                    <div class="piece-feed" aria-hidden="true">
                        @foreach([['ph-hand-coins', 'coral', 'Loan repayment', '+32,000'], ['ph-piggy-bank', 'sky', 'Savings deposit', '+50,000'], ['ph-signature', 'amber', 'Signed by the director', '150,000'], ['ph-users-four', 'violet', 'Shares of the meeting', '+120,000']] as [$icon, $tone, $label, $sum])
                            <div style="--w:{{ $loop->index }}"><i class="ph-fill {{ $icon }} is-{{ $tone }}"></i><span>{{ $label }}<small>Just now</small></span><b>{{ $sum }}</b></div>
                        @endforeach
                    </div>
                    <div class="piece-lift" aria-hidden="true"><strong><i class="ph-fill ph-chart-donut"></i> Money collected<small>December, 12 payments</small></strong>
                        <div class="piece-lift-row"><div class="piece-donut"><svg viewBox="0 0 42 42"><circle cx="21" cy="21" r="15.9"/><circle cx="21" cy="21" r="15.9" pathLength="100" style="--part:81;--from:0;stroke:#1B3A39"/><circle cx="21" cy="21" r="15.9" pathLength="100" style="--part:19;--from:-81;stroke:#E2683C"/></svg><b>3.19M</b></div><p><span style="--c:#1B3A39">Principal <em>2.58M</em><b>81%</b></span><span style="--c:#E2683C">Interest <em>0.60M</em><b>19%</b></span></p></div>
                        <ul class="piece-lift-ways">@foreach([['ph-money', 'Cash', '1.57M'], ['ph-bank', 'Bank', '1.23M'], ['ph-device-mobile', 'Mobile', '0.39M']] as [$icon, $way, $sum])<li><i class="ph-fill {{ $icon }}"></i><span>{{ $way }}<b>{{ $sum }}</b></span></li>@endforeach</ul>
                    </div>
                    <ul class="piece-dots" aria-hidden="true">@foreach(['ph-bank', 'ph-scales', 'ph-shield-check', 'ph-chart-donut'] as $icon)<li><i class="ph-fill {{ $icon }}"></i></li>@endforeach</ul>
                </div>
                @foreach($scenes as $scene)
                    @include('partials.site-board', ['scene' => $loop->iteration])
                @endforeach
                <span class="bars" aria-hidden="true"></span>
                <div class="site-wrap story-words">
                    <div class="story-scenes">
                        <div class="story-scene is-first is-on" data-scene>
                            <h1>Follow a shilling through your institution.</h1>
                            <p>It is saved, lent, paid back and reported. FedhaDesk writes it in the books at every step.</p>
                            <div class="story-buttons">
                                <a href="{{ route('register') }}" class="site-button">Start your {{ $trialDays }}-day free trial</a>
                                <span class="story-hint"><i aria-hidden="true"></i> Scroll to follow it</span>
                            </div>
                        </div>
                        @foreach($scenes as $scene)
                            <div class="story-scene" data-scene><i class="ph-fill {{ $scene['icon'] }} story-icon" aria-hidden="true"></i><h2>{{ $scene['title'] }}</h2><p>{{ $scene['text'] }}</p></div>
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

        <section class="reel" data-reel aria-label="Photos of working people and places">
            @include('partials.site-lines')
            <div class="site-wrap"><h2 class="site-title" data-words>Money that works outdoors.</h2>
                <p class="site-lead">It sits in a net, a sack of rice, a row of tomatoes. Your books should know where it went.</p></div>
            @foreach($reel as $row)
                <div class="reel-row" data-slide="{{ $loop->first ? -1 : 1 }}">
                    @foreach($row as [$file, $caption])
                        <figure><img src="/images/site/{{ $file }}.webp" width="600" height="450" loading="lazy" alt="{{ $caption }}"><figcaption>{{ $caption }}</figcaption></figure>
                    @endforeach
                </div>
            @endforeach
        </section>

        <section id="who" class="who" x-data="{ kind: 'company', kinds: @js($kinds) }" @pick-kind.window="kind = $event.detail">
            @include('partials.site-lines', ['phase' => 3.1, 'tones' => ['#2F5D5B', '#D9703F']])
            <div class="site-wrap">
                <div class="who-top">
                    <div>
                        <h2 class="site-title" data-words>What do you run?</h2>
                        <div class="who-kinds" role="group" aria-label="Kind of institution">
                            @foreach($kinds as $key => $kind)
                                <button type="button" @click="kind = '{{ $key }}'" :aria-pressed="kind === '{{ $key }}'" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><i class="ph-fill {{ $faces[$key][1] }}" aria-hidden="true"></i> {{ $kind['name'] }}</button>
                            @endforeach
                        </div>
                        <p class="who-text" x-text="kinds[kind].text" aria-live="polite">{{ $kinds['company']['text'] }}</p>
                    </div>
                    <div class="who-coin" data-turn aria-hidden="true">
                        @foreach($faces as $key => [$file, $icon])
                            <img src="/images/site/{{ $file }}.webp" width="860" height="860" loading="lazy" alt="" :class="kind === '{{ $key }}' && 'is-on'" class="{{ $loop->first ? 'is-on' : '' }}">
                        @endforeach
                    </div>
                </div>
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

        <section id="apps" class="apps" aria-label="All apps on one page">
            <div class="site-wrap">
                <div class="apps-top"><h2 class="site-title" data-words>Everything opens from here.</h2>
                    <p>Each person signs in to this page. What waits for them stands on top, and under it the apps their role allows.</p></div>
                <div class="apps-view" data-lift>
                    <div class="apps-frame" aria-hidden="true"><i></i><i></i><i></i></div>
                    <picture><source media="(max-width:739px), (max-width:1100px) and (orientation:portrait)" srcset="/images/site/screen-home-small.webp" width="960" height="1008">
                        <img src="/images/site/screen-apps.webp" width="2400" height="1275" loading="lazy" alt="The first page of a sample institution: four shortcuts, the work that waits, and {{ count($apps) }} apps with their icons"></picture>
                </div>
            </div>
        </section>

        <section id="day" class="day" data-day>
            <div class="site-wrap day-in">
                <div class="day-sky">
                    <h2 data-words>One working day</h2>
                    <div class="day-arc" aria-hidden="true"><span class="day-sun" data-sun></span><span class="day-clock" data-clock>08:00</span></div>
                </div>
                <ol>
                    @foreach($hours as [$minute, $icon, $title, $text, $picture])
                        <li data-minute="{{ $minute }}">
                            <div class="day-picture">
                                @if($picture === 'signs')
                                    <div class="day-signs" aria-hidden="true">
                                        @foreach(['Loan officer' => 'M4 34C14 6 24 4 22 26s-14 14-6 2 22-20 24-6-10 16-4 4 16-12 18 0 10 8 16-6 10-10 14 2 14 8 30-8', 'Accountant' => 'M6 30C10 4 26 2 24 18S6 38 14 40s18-24 26-22-6 18 4 14 12-18 18-10-2 14 10 8 18-14 40-6', 'Director' => 'M4 36 22 6l8 30M12 26h18c8-2 12-16 20-12s-8 18 2 18 12-22 20-18-6 16 4 16 14-10 36-14'] as $who => $line)
                                            <div><svg viewBox="0 0 120 46"><path d="{{ $line }}" pathLength="1"/></svg><span><i class="ph-fill ph-seal-check"></i> {{ $who }}</span></div>
                                        @endforeach
                                    </div>
                                @else
                                    <img src="/images/site/{{ $picture }}.webp" loading="lazy" alt="">
                                @endif
                                <i class="ph-fill {{ $icon }} day-icon" aria-hidden="true"></i>
                            </div>
                            <time>{{ sprintf('%02d:%02d', intdiv($minute, 60) % 24, $minute % 60) }}</time><h3>{{ $title }}</h3><p>{{ $text }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        <section id="screens" class="show" data-show style="--screens:{{ count($screens) }}" aria-label="Screens of FedhaDesk">
            <div class="show-stage">
                {{-- Squares like a ledger page; a few of them light up in turn. --}}
                <div class="boxes" data-rest aria-hidden="true">@foreach([[1, 1], [4, 6], [7, 2], [9, 7], [12, 0], [14, 4], [17, 8], [19, 2], [21, 6], [2, 8], [23, 1], [11, 9]] as [$x, $y])<i style="--x:{{ $x }};--y:{{ $y }};--w:{{ $loop->index }}"></i>@endforeach</div>
                <div class="site-wrap show-in">
                    <div class="show-words">
                        <h2 class="site-title" data-words>This is the desk</h2>
                        <ol>
                            @foreach($screens as [$file, $icon, $title, $text, $marks])
                                <li data-item class="{{ $loop->first ? 'is-on' : '' }}">
                                    <i class="ph-fill {{ $icon }}" aria-hidden="true"></i>
                                    <div><h3>{{ $title }}</h3><div class="show-more"><div><p>{{ $text }}</p>
                                        <ul>@foreach($marks as [$small, $label])<li><i class="ph {{ $small }}" aria-hidden="true"></i> {{ $label }}</li>@endforeach</ul></div></div></div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                    <div class="show-deck">
                        @foreach($screens as [$file, $icon, $title])
                            <figure data-screen style="--i:{{ $loop->index }}"><img src="/images/site/{{ $file }}.webp?v=2" width="1440" height="900" loading="lazy" alt="Screen of a sample institution: {{ $title }}"></figure>
                        @endforeach
                        <img class="show-phone" src="/images/site/phone.webp" width="390" height="800" loading="lazy" alt="The dashboard on a phone">
                    </div>
                </div>
            </div>
        </section>

        <section class="wall" data-reel aria-label="Everything in it">
            <div class="site-wrap"><h2 class="site-title" data-words>{{ count($apps) }} apps, {{ $functions->count() }} screens, one set of books.</h2></div>
            @foreach($rows as $row)
                <ul class="wall-row" data-slide="{{ $loop->odd ? -1 : 1 }}">
                    @foreach($row as $item)<li><i class="ph-fill {{ $item['icon'] }}" aria-hidden="true"></i>{{ $item['label'] }}</li>@endforeach
                </ul>
            @endforeach
        </section>

        <section id="certificates" class="cert" aria-label="Certificates of a VICOBA group">
            <picture class="cert-back"><source media="(max-width:739px)" srcset="/images/site/savers-small.webp" width="1100" height="825">
                <img src="/images/site/savers.webp" width="2200" height="1650" loading="lazy" alt="A savings and credit group meets under a tree in Kongwa, Dodoma"></picture>
            <div class="site-wrap cert-in">
                <div class="cert-words">
                    <h2 class="site-title" data-words>A certificate the group can hang on the wall.</h2>
                    <p>Every VICOBA group gets its own, and each member gets one for the shares they hold. Both are made from the group's own records.</p>
                    <ul>
                        <li data-rise><i class="ph-fill ph-certificate" aria-hidden="true"></i><span><strong>For the group</strong>Its name, its number and the seal, ready to print and frame.</span></li>
                        <li data-rise><i class="ph-fill ph-hand-coins" aria-hidden="true"></i><span><strong>For each member</strong>How many shares they hold and what the shares are worth.</span></li>
                        <li data-rise><i class="ph-fill ph-qr-code" aria-hidden="true"></i><span><strong>For anyone who asks</strong>Scan the code to see whether it is real and still stands. No account is needed.</span></li>
                    </ul>
                </div>
                <div class="cert-place">
                    <figure class="cert-papers" data-lift>
                        <img class="cert-shares" src="/images/site/screen-certificate-shares.webp" width="1500" height="1059" loading="lazy" alt="Example of a certificate of shares for one member">
                        <img class="cert-group" src="/images/site/screen-certificate.webp" width="1500" height="1059" loading="lazy" alt="Example of a certificate of recognition for a VICOBA group">
                        <figcaption>Example</figcaption>
                    </figure>
                </div>
            </div>
        </section>

        @if($plans->isNotEmpty())
            <section id="pricing" class="price" x-data="{ yearly: false }">
                @include('partials.site-lines', ['phase' => 5.2])
                <div class="site-wrap">
                    <div class="price-top"><h2 class="site-title" data-words>Pricing</h2>
                        <div class="who-kinds" role="group" aria-label="How you pay"><button type="button" @click="yearly = false" :aria-pressed="! yearly" aria-pressed="true">Monthly</button><button type="button" @click="yearly = true" :aria-pressed="yearly" aria-pressed="false">Yearly</button></div>
                    </div>
                    <p class="site-lead">Everything is free for {{ $trialDays }} days, for up to 50 clients. No card is asked for.</p>
                    <div class="price-plans" style="--plans:{{ min(3, $plans->count()) }}">
                        @foreach($plans as $plan)
                            @php $monthly = (float) $plan->monthly_price; $less = $monthly * (1 - (float) $plan->annual_discount_pct / 100); @endphp
                            <div class="price-plan" data-rise>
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

        <section class="last" data-last>
            <div class="last-frame">
                <img src="/images/site/dusk.webp" srcset="/images/site/dusk-small.webp 900w, /images/site/dusk.webp 1920w" sizes="100vw" alt="" loading="lazy">
                <div class="site-wrap">
                    <div class="last-words">
                        <h2 data-words>Put your first shilling in.</h2>
                        <a href="{{ route('register') }}" class="site-button">Start your free trial <i class="ph ph-arrow-right" aria-hidden="true"></i></a>
                    </div>
                    <ol>
                        @foreach([['ph-buildings', 'Register the institution', 'Its name, its branches and the people who work there.'], ['ph-file-arrow-up', 'Bring your clients', 'From a file you already have, all at once.'], ['ph-hand-coins', 'Take the first payment', 'The books write themselves from there.']] as [$icon, $title, $text])
                            <li data-rise><i class="ph-fill {{ $icon }}" aria-hidden="true"></i><div><strong>{{ $title }}</strong><span>{{ $text }}</span></div></li>
                        @endforeach
                    </ol>
                </div>
            </div>
        </section>
    </main>

    <footer class="foot" x-data>
        <div class="site-wrap">
            <div class="foot-top">
                <div>
                    <a href="{{ route('landing') }}" class="site-name"><img src="/images/mark.svg" alt="" width="36" height="36"> FedhaDesk</a>
                    <p>Loans, savings, VICOBA, insurance, payroll and the books, made for institutions in Tanzania.</p>
                </div>
                <nav aria-label="What you run"><h2>What you run</h2>
                    @foreach($kinds as $key => $kind)<a href="#who" @click="$dispatch('pick-kind', '{{ $key }}')">{{ $kind['name'] }}</a>@endforeach
                </nav>
                <nav aria-label="On this page"><h2>On this page</h2>
                    <a href="#day">A working day</a><a href="#apps">The apps</a><a href="#screens">The screens</a><a href="#certificates">Certificates</a>@if($plans->isNotEmpty())<a href="#pricing">Pricing</a>@endif
                </nav>
                <nav aria-label="Your account"><h2>Your account</h2>
                    <a href="{{ route('login') }}">Sign in</a><a href="{{ route('register') }}">Register an institution</a>
                </nav>
            </div>
            <div class="foot-end">
                <span>© {{ date('Y') }} FedhaDesk</span>
                <a href="{{ route('privacy') }}">Privacy Policy</a><a href="{{ route('terms') }}">Terms of Service</a><a href="{{ route('credits') }}">Photo credits</a>
            </div>
        </div>
    </footer>
</body>
</html>
