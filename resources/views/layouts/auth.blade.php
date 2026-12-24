<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'FedhaDesk')</title>

    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css">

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
            <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 text-[#D3E3E1]">
                <p class="text-sm">Built for Tanzanian microfinance institutions</p>
                {{-- The licence of the photo asks for this line. --}}
                <p class="text-xs">Photo, cropped: <a class="underline" href="https://commons.wikimedia.org/wiki/File:TanzaniaTraditional_Market_02.jpg" target="_blank" rel="noopener">Dieglop</a>, <a class="underline" href="https://creativecommons.org/licenses/by-sa/4.0/" target="_blank" rel="noopener license">CC BY-SA 4.0</a></p>
            </div>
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
</body>
</html>
