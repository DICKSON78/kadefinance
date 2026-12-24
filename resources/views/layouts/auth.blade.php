<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'KADEFinance')</title>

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
        <aside class="hidden lg:flex flex-col justify-between bg-[#2F5D5B] text-white p-12 sticky top-0 h-screen">
            <a href="{{ route('landing') }}" class="flex items-center gap-2.5 text-lg font-semibold">
                <img src="/images/mark.svg" alt="" width="32" height="32"> KADEFinance
            </a>
            <div>
                <p class="text-3xl font-semibold leading-snug max-w-sm text-balance">Loans, savings and the books, in one place.</p>
                <p class="mt-3 max-w-sm text-[#D3E3E1]">Every disbursement, repayment and deposit is posted to your accounts as it happens.</p>
                <div class="flex flex-wrap gap-2 mt-8" aria-hidden="true">
                    @foreach(\App\Support\AppRegistry::forInstitutions() as $app)
                        <span class="app-mark app-mark-md !bg-white/10 !text-white"><i class="ph-fill {{ $app['icon'] }}"></i></span>
                    @endforeach
                </div>
            </div>
            <p class="text-sm text-[#B5D0CD]">Built for Tanzanian microfinance institutions</p>
        </aside>

        <main class="flex items-center justify-center px-6 py-10 min-h-screen">
            <div class="w-full @yield('auth-width', 'max-w-sm')">
                <a href="{{ route('landing') }}" class="lg:hidden flex items-center gap-2 font-semibold mb-8">
                    <img src="/images/mark.svg" alt="" width="28" height="28"> KADEFinance
                </a>
                @yield('content')
            </div>
        </main>
    </div>
</body>
</html>
