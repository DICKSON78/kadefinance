<!DOCTYPE html>
<html translate="no" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'FedhaDesk')</title>

    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    {{-- The app starts at the sign-in page; opening an account belongs to the website. --}}
    @includeUnless(request()->routeIs('register'), 'partials.app-head')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        html { visibility: hidden; opacity: 0; }
        html.css-ready { visibility: visible; opacity: 1; transition: opacity 0.15s ease; }
    </style>
</head>
<body class="bg-white">
    <script>document.documentElement.classList.add('css-ready');</script>

    <div class="min-h-screen lg:grid lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)]">
        <aside class="auth-aside hidden lg:flex flex-col justify-between text-white p-12 sticky top-0 h-screen">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5 text-lg font-semibold">
                <img src="/images/mark.svg" alt="" width="32" height="32"> FedhaDesk
            </a>
            <div class="mt-auto mb-12">
                <p class="text-3xl font-semibold leading-snug max-w-sm text-balance">Loans, savings and the books, in one place.</p>
                <p class="mt-3 max-w-sm text-[#E3EEEC]">Every disbursement, repayment and deposit is posted to your accounts as it happens.</p>
                <div class="flex flex-wrap gap-2 mt-8" aria-hidden="true">
                    @foreach(\App\Support\AppRegistry::forInstitutions() as $app)
                        <span class="app-mark app-mark-md !bg-white/15 !text-white"><i class="ph-fill {{ $app['icon'] }}"></i></span>
                    @endforeach
                </div>
            </div>
            {{-- The licence of the photo asks for a credit; it is at the end of the terms page. --}}
            <p class="text-sm text-[#D3E3E1]">Built for Tanzanian microfinance institutions</p>
        </aside>

        <main class="auth-main flex items-center justify-center px-4 sm:px-6 py-10 min-h-screen">
            @include('partials.launcher-backdrop')
            <div class="w-full @yield('auth-width', 'max-w-md')">
                <a href="{{ route('landing') }}" class="lg:hidden flex items-center gap-2 font-semibold mb-8">
                    <img src="/images/mark.svg" alt="" width="28" height="28"> FedhaDesk
                </a>
                <div class="auth-panel">@yield('content')</div>
            </div>
        </main>
    </div>
    @include('partials.result', ['stays' => true])
</body>
</html>
