<!DOCTYPE html>
<html translate="no" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'FedhaDesk')</title>
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/regular/style.css" integrity="sha384-6p9AefaqUhEVheRlj1mpAkbngHXy9mbYMrIdcIt4Jlc9lOLIablJq3bBsLOjGwZ7" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@phosphor-icons/web@2.1.1/src/fill/style.css" integrity="sha384-pPVoXE8ft+zxKtxIDDI7SfTK6y95NHm4qa+hKEg/hs8VkjW5IP+9/dGOPCbDpUPl" crossorigin="anonymous">
    @vite(['resources/css/app.css'])
    <style>
        body { margin:0; background:#ffffff; font-family:'Poppins',system-ui,sans-serif; color:#27272a; }
        .pub-top { background:#2F5D5B; padding:14px 0; }
        .pub-wrap { max-width:860px; margin:0 auto; padding:0 24px; }
        .pub-brand { display:flex; align-items:center; gap:10px; text-decoration:none; }
        .pub-brand-badge { display:flex; }
        .pub-brand img { width:30px; height:30px; }
        .pub-brand-name { font-size:17px; font-weight:700; }
        .pub-brand-a { color:#ffffff; }
        .pub-brand-b { color:#ffffff; }
        .pub-title { font-size:28px; font-weight:800; margin:36px 0 4px; color:#122827; }
        .pub-meta { font-size:13px; color:#8a8a8a; margin-bottom:24px; }
        .pub-body { line-height:1.75; font-size:15px; }
        .pub-body h2 { font-size:19px; font-weight:700; color:#2F5D5B; margin:28px 0 8px; }
        .pub-body p { margin:0 0 14px; }
        .pub-body ul { margin:0 0 14px; padding-left:22px; }
        .pub-body a { color:#2F5D5B; }
        .pub-footer { border-top:1px solid #e4e4e7; margin-top:48px; padding:22px 0 34px; font-size:13px; color:#8a8a8a; display:flex; justify-content:space-between; gap:16px; flex-wrap:wrap; }
        .pub-footer a { color:#2F5D5B; text-decoration:none; margin-left:18px; }
    </style>
</head>
<body>
    <div class="pub-top">
        <div class="pub-wrap">
            <a class="pub-brand" href="{{ route('landing') }}">
                <span class="pub-brand-badge"><img src="/images/mark.svg" alt=""></span>
                <span class="pub-brand-name"><span class="pub-brand-a">Fedha</span><span class="pub-brand-b">Desk</span></span>
            </a>
        </div>
    </div>

    <div class="pub-wrap pub-body">
        <div class="pub-title">@yield('heading')</div>
        <div class="pub-meta">@yield('meta')</div>
        @yield('content')
    </div>

    <div class="pub-wrap pub-footer">
        <span>© {{ date('Y') }} FedhaDesk. All rights reserved.</span>
        <div>
            <a href="{{ route('privacy') }}">Privacy Policy</a>
            <a href="{{ route('terms') }}">Terms of Service</a>
        </div>
    </div>
</body>
</html>