{{-- Needs no database, session or built assets: any of them may be what failed. --}}
<!DOCTYPE html>
<html translate="no" lang="en">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') - FedhaDesk</title>
    <link rel="icon" type="image/svg+xml" href="/images/mark.svg">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #F4F5FA; color: #1F2937; font-family: Poppins, system-ui, sans-serif; }
        main { width: 100%; max-width: 460px; background: #fff; border-radius: 16px; padding: 36px 32px; box-shadow: 0 1px 12px rgb(31 41 55 / 8%); }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 600; margin-bottom: 28px; }
        h1 { font-size: 22px; line-height: 1.3; margin: 0 0 8px; }
        p { margin: 0 0 12px; font-size: 15px; line-height: 1.6; color: #4B5563; overflow-wrap: anywhere; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 24px; }
        a { display: inline-block; padding: 10px 18px; border-radius: 8px; font-size: 14px; font-weight: 600; text-decoration: none; background: #2F5D5B; color: #fff; }
        a:hover { background: #244A48; }
        a:focus-visible { outline: 3px solid #6E72A8; outline-offset: 2px; }
        a.plain { background: #fff; color: #1F2937; border: 1px solid #D0D5E3; }
    </style>
</head>
<body>
    <main>
        <div class="brand"><img src="/images/mark.svg" alt="" width="28" height="28"> FedhaDesk</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        @yield('more')
        <div class="actions">
            @section('actions')
                <a href="/home">Go to home</a>
                <a class="plain" href="javascript:history.back()">Go back</a>
            @show
        </div>
    </main>
</body>
</html>
