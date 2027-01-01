<!DOCTYPE html>
<html translate="no" lang="{{ app()->getLocale() }}" data-days="{{ app()->getLocale() }}">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="csrf-token" content="{{ csrf_token() }}"><meta name="robots" content="noindex">
    <title>@yield('title') - {{ $institution->name }}</title>
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <style>.client-head,.kade-btn-primary,.kade-chip.active{background-color:{{ $colour }}!important;color:#fff!important;border-color:{{ $colour }}!important}</style>
</head>
<body class="bg-[#F6F7FB] min-h-screen flex flex-col">
    <header class="client-head">
        <div class="max-w-3xl mx-auto px-4 py-4 flex items-center justify-between gap-3">
            <a href="{{ $client || isset($insured) ? route($pages.'.home', $institution->code) : url()->current() }}" class="font-semibold text-lg min-w-0 break-words flex items-center gap-3">@if($logo)<img src="{{ $logo }}" alt="" class="h-11 w-auto max-w-32 object-contain bg-white rounded-lg p-1 shrink-0">@endif<span class="min-w-0">{{ $institution->name }}</span></a>
            <a href="{{ route('portal.language', [$institution->code, app()->getLocale() === 'sw' ? 'en' : 'sw']) }}" class="text-sm underline shrink-0 py-2">{{ app()->getLocale() === 'sw' ? 'English' : 'Kiswahili' }}</a>
        </div>
    </header>
    @if($client)
        <nav class="bg-white border-b border-gray-200"><div class="max-w-3xl mx-auto px-4 py-2 flex flex-wrap items-center gap-2">
            <a href="{{ route('portal.home', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('portal.home', 'portal.loan') ? 'active' : '' }}">{{ __('My accounts') }}</a>
            <a href="{{ route('portal.ask', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('portal.ask') ? 'active' : '' }}">{{ __('Ask for a loan') }}</a>
            <a href="{{ route('portal.statement', $institution->code) }}" class="kade-chip shrink-0">{{ __('Statement') }}</a>
            <a href="{{ route('portal.complain', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('portal.complain') ? 'active' : '' }}">{{ __('Complaints') }}</a>
            <form method="POST" action="{{ route('portal.leave', $institution->code) }}" class="shrink-0">@csrf<button type="submit" class="kade-chip">{{ __('Sign out') }}</button></form>
        </div></nav>
    @endif
    @isset($insured)
        <nav class="bg-white border-b border-gray-200"><div class="max-w-3xl mx-auto px-4 py-2 flex flex-wrap items-center gap-2">
            <a href="{{ route('insured.home', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('insured.home', 'insured.policy', 'insured.claim') ? 'active' : '' }}">{{ __('My insurance') }}</a>
            <a href="{{ route('insured.report', $institution->code) }}" class="kade-chip shrink-0 {{ request()->routeIs('insured.report') ? 'active' : '' }}">{{ __('Report a loss') }}</a>
            <form method="POST" action="{{ route('insured.leave', $institution->code) }}" class="shrink-0">@csrf<button type="submit" class="kade-chip">{{ __('Sign out') }}</button></form>
        </div></nav>
    @endisset
    <main class="@yield('width', 'max-w-3xl') w-full mx-auto px-4 py-6 flex-1">
        @yield('content')
    </main>
    <footer class="max-w-3xl w-full mx-auto px-4 py-6 text-sm text-gray-600">{{ $institution->name }}{{ $institution->phone ? ', '.$institution->phone : '' }}</footer>
    @include('partials.result', ['stays' => true, 'speaks' => true])
</body>
</html>
