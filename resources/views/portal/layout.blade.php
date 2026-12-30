<!DOCTYPE html>
<html translate="no" lang="{{ app()->getLocale() }}">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex">
    <title>@yield('title') - {{ $institution->name }}</title>
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#F6F7FB] min-h-screen flex flex-col">
    <header class="bg-[#2F5D5B] text-white">
        <div class="max-w-3xl mx-auto px-4 py-4 flex items-center justify-between gap-3">
            <a href="{{ $client ? route('portal.home', $institution->code) : url()->current() }}" class="font-semibold text-lg min-w-0 break-words">{{ $institution->name }}</a>
            <a href="{{ route('portal.language', [$institution->code, app()->getLocale() === 'sw' ? 'en' : 'sw']) }}" class="text-sm underline shrink-0 py-2">{{ app()->getLocale() === 'sw' ? 'English' : 'Kiswahili' }}</a>
        </div>
    </header>
    @if($client)
        <nav class="bg-white border-b border-gray-200"><div class="max-w-3xl mx-auto px-4 py-2 flex flex-wrap items-center gap-2">
            <a href="{{ route('portal.home', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('portal.home', 'portal.loan') ? 'active' : '' }}">{{ __('My accounts') }}</a>
            <a href="{{ route('portal.ask', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('portal.ask') ? 'active' : '' }}">{{ __('Ask for a loan') }}</a>
            <a href="{{ route('portal.statement', $institution->code) }}" class="kade-chip shrink-0">{{ __('Statement') }}</a>
            <form method="POST" action="{{ route('portal.leave', $institution->code) }}" class="shrink-0">@csrf<button type="submit" class="kade-chip">{{ __('Sign out') }}</button></form>
        </div></nav>
    @endif
    <main class="max-w-3xl w-full mx-auto px-4 py-6 flex-1">
        @if(session('success'))<div class="notice notice-info mb-4" role="status"><span class="mark mark-success text-xl" aria-hidden="true"><i class="ph-fill ph-seal-check"></i></span><span>{{ session('success') }}</span></div>@endif
        @if($errors->any())<div class="notice notice-danger mb-4" role="alert"><span class="mark mark-error text-xl" aria-hidden="true"><i class="ph-fill ph-x-circle"></i></span><span>{{ implode(' ', array_unique($errors->all())) }}</span></div>@endif
        @yield('content')
    </main>
    <footer class="max-w-3xl w-full mx-auto px-4 py-6 text-sm text-gray-600">{{ $institution->name }}{{ $institution->phone ? ', '.$institution->phone : '' }}</footer>
</body>
</html>
