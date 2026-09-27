<table style="width:100%; border-collapse:collapse; margin-bottom:14px;">
    <tr>
        <td style="width:70%; padding:0;">
            <div style="font-size:17px; font-weight:bold; color:#800020;">{{ $institution?->name ?? 'KADEFinance Institution' }}</div>
            <div style="font-size:9.5px; color:#374151; margin-top:3px;">
                {{ $institution?->address ?? '' }}<br>
                Tel: {{ $institution?->phone ?? '' }} &nbsp;|&nbsp; Email: {{ $institution?->email ?? '' }}
                @if ($institution?->tin_no) &nbsp;|&nbsp; TIN: {{ $institution?->tin_no }} @endif
            </div>
            <div style="font-size:9.5px; color:#374151; margin-top:3px;">
                BOT Licence: {{ $institution?->bot_license_no ?? 'Pending' }}
                @if ($institution?->mfi_tier) &nbsp;|&nbsp; Tier: {{ $institution?->mfi_tier }} @endif
                @if ($institution?->bot_supervision) &nbsp;|&nbsp; {{ $institution?->bot_supervision }} @endif
            </div>
        </td>
        <td style="width:30%; text-align:right; vertical-align:top; padding:0;">
            <div style="font-size:12px; font-weight:bold; color:#374151;">BOT RETURNS</div>
            @if ($asOf ?? null)
            <div style="font-size:9.5px; color:#6b7280; margin-top:2px;">As at {{ \Carbon\Carbon::parse($asOf)->format('d F Y') }}</div>
            @endif
        </td>
    </tr>
</table>
<div style="border-bottom:2px solid #800020; margin-bottom:2px;"></div>
<div style="border-bottom:1px solid #e8b44c; margin-bottom:14px;"></div>