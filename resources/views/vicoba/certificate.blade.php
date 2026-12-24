<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Share Capital Certificate</title>
    <style>
        body { font-family: 'dejavu sans', sans-serif; background:#fff; color:#111827; }
        .page {
            width: 190mm; margin: 0 auto; padding: 14mm 12mm;
            border: 6px double #2F5D5B;
        }
        .top { text-align:center; margin-bottom: 10mm; }
        .inst { font-size: 22px; font-weight: bold; color:#2F5D5B; letter-spacing:1px; }
        .gname { font-size: 15px; font-weight:bold; color:#374151; margin-top:2mm; }
        .sub { font-size: 11px; color:#6b7280; }
        .title { text-align:center; margin: 10mm 0 8mm; }
        .title h1 { font-size: 26px; letter-spacing: 3px; color:#2F5D5B; margin:0; }
        .title p { font-size: 12px; color:#6b7280; margin:2mm 0 0; }
        .cert-no { float: right; font-size: 11px; color:#6b7280; }
        .body { font-size: 13px; line-height: 2; text-align:center; margin: 8mm 0; }
        .body b.big { font-size: 17px; }
        .seal { text-align:center; margin-top: 12mm; }
        .sign {
            display: flex; justify-content: space-between; margin-top: 18mm;
            font-size: 11px;
        }
        .sign div { width: 45%; text-align:center; }
        .sign .line { border-top: 1px solid #374151; padding-top: 2mm; }
        .stamp {
            display:inline-block; margin-top: 2mm; border: 3px double #2F5D5B; padding: 4mm 6mm;
            color:#2F5D5B; font-weight:bold; font-size: 12px; text-transform: uppercase;
            transform: rotate(-8deg);
        }
    </style>
</head>
<body>
<div class="page">
    <div class="top">
        <div class="inst">{{ $institution->name ?? 'KADEFinance' }}</div>
        <div class="gname">{{ $member->group->name }} ({{ $member->group->code }})</div>
        <div class="sub">{{ $institution->address ?? '' }} · Tel: {{ $institution->phone ?? '' }} @if ($institution->bot_license_no) · BOT Licence: {{ $institution->bot_license_no }} @endif</div>
    </div>

    <div class="title">
        <div class="cert-no">Certificate No: <b>{{ $certNo }}</b></div>
        <h1>SHARE CAPITAL</h1>
        <p>CERTIFICATE OF MEMBERSHIP AND CONTRIBUTED SHARES IN THE VICOBA LOAN FUND</p>
        <p style="border-top:1px solid #e5e7eb; margin-top:3mm;"></p>
    </div>

    <div class="body">
        <p>This is to certify that</p>
        <p><b class="big">{{ $member->client->full_name }}</b></p>
        <p>
            being Member No. <b>{{ $member->member_no }}</b>
            @if ($member->client->date_of_birth) born {{ $member->client->date_of_birth->format('d M Y') }} @endif
            @if ($member->client->id_number) · ID: {{ $member->client->id_number }} @endif
            @if ($member->client->phone) · Tel: {{ $member->client->phone }} @endif
        </p>
        <p>is a registered member of the above VICOBA group and has contributed</p>
        <p style="font-size:16px; font-weight:bold; color:#2F5D5B;">TZS {{ number_format($member->share_capital, 2) }}<br>
            <span style="font-weight:normal; font-size:12px; color:#374151;">
                ({{ $shares }} share(s) of TZS {{ number_format($member->group->config['share_value']) }} each)
            </span>
        </p>
        <p>in the group Share Capital / Loan Fund, with an additional social fund contribution of TZS {{ number_format($member->social_fund, 2) }}.</p>
    </div>

    <div class="sign">
        <div>
            <div class="line">Chairperson</div>
            <div style="margin-top:2mm;">{{ $member->group->config['chairperson'] ?? '____________________' }}</div>
        </div>
        <div>
            <div class="line">Treasurer</div>
            <div style="margin-top:2mm;">{{ $member->group->config['treasurer'] ?? '____________________' }}</div>
        </div>
    </div>

    <div class="seal">
        <div class="stamp">Official Stamp · {{ $institution->name ?? '' }} · {{ $member->group->name }}</div>
    </div>

    <p style="text-align:center; font-size:10px; color:#9ca3af; margin-top:6mm;">
        Issued {{ now()->format('d F Y') }} · {{ $certNo }} · This certificate evidences {{ $member->client->full_name }}'s shareholding in the group loan fund.
    </p>
</div>
</body>
</html>