<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'KADEFinance')</title>
    <style>
        body { font-family: 'DejaVu Sans', Arial, sans-serif; color: #111; margin: 0; }
        * { box-sizing: border-box; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border-bottom: 1px solid #ddd; padding: 6px 10px; font-size: 11px; }
        thead th { background: #fafafa; text-align: left; font-weight: 700; }
        .no-print { display: none !important; }
        @@media print {
            @@page { size: A4 portrait; margin: 14mm 12mm; }
        }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>