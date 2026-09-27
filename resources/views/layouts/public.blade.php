<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'KADEFinance')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    @vite(['resources/css/app.css'])
    <style>
        body { margin:0; background:#ffffff; font-family:'Outfit',system-ui,sans-serif; color:#27272a; }
        .pub-top { background:#1a0a0e; padding:18px 0; border-bottom:2px solid #e8b44c; }
        .pub-wrap { max-width:860px; margin:0 auto; padding:0 24px; }
        .pub-brand { display:flex; align-items:center; gap:10px; text-decoration:none; }
        .pub-brand-badge { width:38px; height:38px; border-radius:50%; border:2px solid #e8b44c; display:flex; align-items:center; justify-content:center; background:#fff; overflow:hidden; box-shadow:0 2px 8px rgba(232,180,76,.4); }
        .pub-brand img { width:20px; height:20px; }
        .pub-brand-name { font-size:17px; font-weight:700; }
        .pub-brand-a { color:#e8b44c; }
        .pub-brand-b { color:#ffffff; }
        .pub-title { font-size:28px; font-weight:800; margin:36px 0 4px; color:#1a0a0e; }
        .pub-meta { font-size:13px; color:#8a8a8a; margin-bottom:24px; }
        .pub-body { line-height:1.75; font-size:15px; }
        .pub-body h2 { font-size:19px; font-weight:700; color:#800020; margin:28px 0 8px; }
        .pub-body p { margin:0 0 14px; }
        .pub-body ul { margin:0 0 14px; padding-left:22px; }
        .pub-body a { color:#800020; }
        .pub-footer { border-top:1px solid #e4e4e7; margin-top:48px; padding:22px 0 34px; font-size:13px; color:#8a8a8a; display:flex; justify-content:space-between; gap:16px; flex-wrap:wrap; }
        .pub-footer a { color:#800020; text-decoration:none; margin-left:18px; }
    </style>
</head>
<body>
    <div class="pub-top">
        <div class="pub-wrap">
            <a class="pub-brand" href="{{ route('landing') }}">
                <span class="pub-brand-badge"><img src="/images/icon_gold.svg" alt=""></span>
                <span class="pub-brand-name"><span class="pub-brand-a">KADE</span><span class="pub-brand-b">Finance</span></span>
            </a>
        </div>
    </div>

    <div class="pub-wrap pub-body">
        <div class="pub-title">@yield('heading')</div>
        <div class="pub-meta">@yield('meta')</div>
        @yield('content')
    </div>

    <div class="pub-wrap pub-footer">
        <span>© {{ date('Y') }} KADEFinance. All rights reserved.</span>
        <div>
            <a href="{{ route('privacy') }}">Privacy Policy</a>
            <a href="{{ route('terms') }}">Terms of Service</a>
        </div>
    </div>
</body>
</html>