@php
    use Illuminate\Support\Carbon;
    $isShares = $certificate->member_id !== null;
    $home = 'FedhaDesk';
    $fonts = resource_path('fonts/poppins');
    $length = mb_strlen($about['name']);
    $facts = array_filter($isShares ? [
        'Member number' => $about['member_no'], 'Shares' => number_format($about['shares']), 'One share' => 'TZS '.number_format($about['share_value']), 'Savings cycle' => $about['cycle'],
    ] : [
        'Members' => number_format($about['members']), 'Meets on' => $about['meets'], 'One share' => 'TZS '.number_format($about['share_value']), 'Savings cycle' => $about['cycle'],
    ], fn ($value) => filled($value));
    $signs = $isShares
        ? ['Chairperson' => $about['leaders']['Chairperson'] ?? null, 'Treasurer' => $about['leaders']['Treasurer'] ?? null]
        : ['Authorised signature' => $home, 'Chairperson' => $about['leaders']['Chairperson'] ?? null];
@endphp
<!DOCTYPE html>
<html translate="no" lang="en">
<head><meta name="color-scheme" content="only light"><meta name="google" content="notranslate">
<meta charset="utf-8"><meta name="viewport" content="width=1180">
<title>{{ $isShares ? 'Share certificate' : 'Group certificate' }} {{ $certificate->number }}</title>
@unless($isPdf)<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap">@endunless
<style>
@if($isPdf)
    @foreach(['Regular' => 400, 'Medium' => 500, 'SemiBold' => 600, 'Bold' => 700] as $file => $weight)
    @font-face{font-family:Poppins;font-weight:{{ $weight }};src:url("{{ $fonts }}/Poppins-{{ $file }}.ttf") format("truetype")}
    @endforeach
@endif
@page{size:A4 landscape;margin:0}
*{margin:0;padding:0}
body{font-family:Poppins,'dejavu sans',sans-serif;color:#1A2233;font-size:14px;line-height:1.5}
.sheet{position:relative;width:1122px;height:792px;overflow:hidden;background:#fff}
.sheet div,.sheet img,.sheet table{position:absolute}
.sheet div div{position:static}
.paper{left:0;top:0;width:1122px;height:794px}
.name1{left:206px;top:110px;font-size:27px;font-weight:600;line-height:34px}.name2{left:207px;top:143px;font-size:14px;line-height:20px;color:#5C6478}
.motto{right:120px;top:114px;font-size:12px;font-weight:600;letter-spacing:.5px;text-align:right}.motto span{color:#D9623A}.motto i{color:#B9BDD0;font-style:normal;font-weight:400;padding:0 7px}
.rule{right:58px;top:121px;width:52px;height:5px;background:#E4E5F2}
.of{left:408px;top:150px;font-size:32px;font-weight:500;letter-spacing:1px;line-height:38px}
.kind{left:406px;top:187px;font-size:52px;font-weight:700;letter-spacing:2px;line-height:62px;color:#D9623A}
.left{left:138px;width:230px}.label{font-size:14px;color:#4A5168}.value{font-size:17px;font-weight:600;line-height:24px}
.to{left:408px;top:292px;font-size:20px;font-weight:500}
.who{left:408px;top:320px;width:600px;font-weight:700;color:#2F5D5B}
.text{left:408px;top:376px;width:590px;font-size:14.5px;line-height:23px;color:#2E3646}.text b{font-weight:600;color:#1A2233}.text .home{color:#D9623A;font-weight:500}
.facts{left:408px;top:488px;width:590px;border-collapse:collapse}.facts td{border-left:3px solid #FCC077;padding:0 8px 0 12px;vertical-align:top;width:25%}.facts .label{font-size:12px}.facts .value{font-size:15px;line-height:21px}
.sign{top:622px;width:190px;text-align:center}.sign .line{border-top:1.5px solid #1A2233;font-size:13px;font-weight:600;padding-top:5px}.sign .by{font-size:12px;color:#4A5168;line-height:16px}
.badge{left:844px;top:530px;width:176px;height:176px}
.foot{left:138px;top:690px;width:690px;font-size:11px;line-height:16px;color:#4A5168}
@unless($isPdf)
    body{background:#F0F1F7;padding:24px 0 40px}.sheet{margin:0 auto;box-shadow:0 2px 16px #4e518633}
    .bar{width:1122px;margin:0 auto 16px;text-align:right}.bar a,.bar button{display:inline-block;margin-left:8px;padding:10px 18px;border:0;border-radius:10px;font:600 14px Poppins,sans-serif;text-decoration:none;cursor:pointer;color:#fff;background:#2F5D5B}.bar a{color:#1A2233;background:#fff}
    @media print{body{background:#fff;padding:0;width:297mm}.bar{display:none}.sheet{box-shadow:none;margin:0;-webkit-print-color-adjust:exact;print-color-adjust:exact}}
@endunless
</style>
</head>
<body>
@unless($isPdf)<div class="bar"><a href="{{ request()->fullUrlWithQuery(['view' => 'pdf', 'download' => 1]) }}">Download PDF</a><button type="button" onclick="window.print()">Print</button></div>@endunless
<div class="sheet">
    <img class="paper" src="{{ $paper }}" alt="">
    <img src="{{ $mark }}" alt="" style="left:138px;top:109px;width:56px;height:56px">
    <div class="name1">FedhaDesk</div><div class="name2">Microfinance ERP</div>
    <div class="motto">SAVE<i>|</i><span>LEND</span><i>|</i>GROW</div><div class="rule"></div>

    <div class="of">CERTIFICATE OF</div>
    <div class="kind">{{ $isShares ? 'SHARES' : 'RECOGNITION' }}</div>

    <div class="left" style="top:398px"><div class="label">Certificate No:</div><div class="value">{{ $certificate->number }}</div><div class="label" style="margin-top:4px">Date of issue:</div><div class="value">{{ $certificate->issued_on->format('d M Y') }}</div></div>
    <img src="{{ $qr }}" alt="QR code that opens the page to check this certificate" style="left:132px;top:518px;width:122px;height:122px">
    <div style="left:138px;top:641px;font-size:11px;color:#4A5168">Scan to check it is real</div>

    <div class="to">Presented to</div>
    <div class="who" style="font-size:{{ $length > 46 ? 20 : ($length > 32 ? 25 : 34) }}px;line-height:{{ $length > 46 ? 28 : 50 }}px">{{ mb_strtoupper($about['name']) }}</div>
    <div class="text">
        @if($isShares)
            who is a member of <b>{{ $about['group'] }}</b>@if($about['joined']) since {{ Carbon::parse($about['joined'])->format('d F Y') }}@endif, and holds <b>{{ number_format($about['shares']) }} {{ Str::plural('share', $about['shares']) }}</b> worth <b>TZS {{ number_format($about['share_capital']) }}</b> in the savings of the group on the day of issue. The group is served by <span class="home">{{ $home }}</span>.
        @else
            a VICOBA savings and lending group{{ $about['place'] ? ' of '.$about['place'] : '' }}@if($about['registration_no']), registered under number <b>{{ $about['registration_no'] }}</b>@if($about['registered_at']) on {{ Carbon::parse($about['registered_at'])->format('d F Y') }}@endif{{ '' }}@endif, which saves, lends to its members and keeps its books with <span class="home">{{ $home }}</span>.
            @if($about['leaders']['Secretary'] || $about['leaders']['Treasurer'])<br>{{ collect($about['leaders'])->only(['Secretary', 'Treasurer'])->filter()->map(fn ($name, $role) => $role.': '.$name)->implode('. ') }}.@endif
        @endif
    </div>
    <table class="facts"><tr>@foreach($facts as $label => $value)<td><span class="label">{{ $label }}</span><br><span class="value">{{ $value }}</span></td>@endforeach</tr></table>

    @foreach($signs as $label => $by)<div class="sign" style="left:{{ 408 + $loop->index * 214 }}px"><div class="line">{{ $label }}</div><div class="by">{{ $by }}</div></div>@endforeach
    <img class="badge" src="{{ $badge }}" alt="Gold seal of {{ $home }}">
    @unless($isShares)<div class="foot">The certificate of registration is the one from the Bank of Tanzania or its delegated authority.</div>@endunless
</div>
</body>
</html>
