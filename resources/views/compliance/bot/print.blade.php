@extends('layouts.app')

@section('title', $schema['title'] . ' - BOT Return')

@section('content')
@php
    $fields = [];
    foreach ($schema['sections'] as $_sec) foreach ($_sec['fields'] as $_f) $fields[$_f[0]] = ['label' => $_f[1], 'type' => $_f[2]];
    $fmt = function ($v, $t) {
        $v = (float) ($v ?? 0);
        return match ($t) {
            'rate' => rtrim(rtrim(number_format($v, 2), '0'), '.') . '%',
            'int'  => number_format($v, 0),
            default => number_format($v, 2),
        };
    };
@endphp

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-center gap-3">
        <div class="flex-1">
            <p class="text-sm text-gray-600">Prepare the {{ $schema['id'] }} return on A4 for filing with the Bank of Tanzania.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('compliance.bot.editor', ['report' => $schema['id'], 'year' => $botReturn->year, 'quarter' => $botReturn->quarter]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Back to Editor</a>
            <button onclick="window.print()" class="kade-btn kade-btn-primary"><i class="ph ph-printer"></i> Print</button>
            <a href="{{ route('compliance.bot.print', ['report' => $schema['id'], 'year' => $botReturn->year, 'quarter' => $botReturn->quarter, 'view' => 'pdf']) }}" data-look="pdf" data-look-url="{{ route('compliance.bot.print', ['report' => $schema['id'], 'year' => $botReturn->year, 'quarter' => $botReturn->quarter, 'view' => 'pdf']) }}" data-look-name="{{ $schema['id'] }} return" class="kade-btn kade-btn-gold"><i class="ph ph-file-pdf"></i> PDF</a>
        </div>
    </div>
</div>

<div class="card bot-print-sheet">
    <div class="card-body">
        <div style="text-align:center; margin-bottom:18px;">
            <h1 style="font-size:15px; margin:0; color:#4E5186;">BANK OF TANZANIA</h1>
            <h2 style="font-size:13px; margin:4px 0 12px; letter-spacing:.1em;">RECOMMENDED REPORTING TOOL</h2>
            <h3 style="font-size:17px; margin:0 0 4px; text-transform:uppercase;">{{ $schema['title'] }}</h3>
            <p style="margin:2px 0; font-size:13px;">{{ $schema['subtitle'] }}</p>
            <p style="margin:4px 0; font-size:13px; font-weight:600;">FOR THE QUARTER ENDED {{ $botReturn->periodEnd()->format('d F Y') }}</p>
            <p style="margin:2px 0; font-size:12px; color:#4b5563;">{{ $institution?->name }}</p>
            <p style="margin:0; font-size:12px; color:#4b5563;">
                BOT Licence: {{ $institution?->bot_license_no ?? '—' }}
                @if($institution?->tin_no) | TIN: {{ $institution?->tin_no }} @endif
                | MFI Tier: {{ $institution?->mfi_tier ?? '—' }}
            </p>
        </div>

        @if($schema['kind'] === 'single')
            @php $d = $entries->first()?->data ?? []; @endphp
            @if(!count($d))
                <p class="text-center text-gray-400 py-6"><i class="ph ph-info"></i> No figures entered for this quarter yet.</p>
            @else
            <table class="kade-table">
                <tbody>
                    @foreach ($schema['sections'] as $section)
                        <tr>
                            <td colspan="2" style="background:#F7F8FC; font-weight:700; font-size:11px; letter-spacing:.08em; text-transform:uppercase; color:#4b5563;">{{ $section['label'] }}</td>
                        </tr>
                        @foreach ($section['fields'] as [$k, $l, $t])
                            <tr>
                                <td>{{ $l }}</td>
                                <td class="text-right font-semibold w-44">{{ $fmt($d[$k] ?? 0, $t) }}</td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
            @endif
        @elseif($schema['id'] === 'msp2_07')
            @if(!count($entries))
                <p class="text-center text-gray-400 py-6"><i class="ph ph-info"></i> No entries recorded for this quarter yet.</p>
            @else
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Bank / Financial Institution</th>
                            <th>Transaction Type</th>
                            <th>Currency</th>
                            <th class="text-right">Amount (TZS Equivalent)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $e)
                            <tr>
                                <td>{{ $e->reference_label }}</td>
                                <td>{{ $e->data['transaction_type'] ?? '—' }}</td>
                                <td>{{ ($e->data['currency'] ?? '') === 'TZS' ? 'TZS' : 'Foreign Currency' }}</td>
                                <td class="text-right font-semibold">{{ number_format((float) ($e->data['amount'] ?? 0), 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        @else
            @if(!count($entries))
                <p class="text-center text-gray-400 py-6"><i class="ph ph-info"></i> No line items recorded for this quarter yet.</p>
            @else
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>{{ $schema['label'] }}</th>
                            @foreach ($fields as $f)
                                <th class="whitespace-nowrap">{{ $f['label'] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($entries as $e)
                            <tr>
                                <td class="font-medium">{{ $e->reference_label }}</td>
                                @foreach ($fields as $k => $f)
                                    <td class="text-right whitespace-nowrap">
                                        @if($f['type'] === 'money')
                                            {{ number_format((float) ($e->data[$k] ?? 0), 2) }}
                                        @else
                                            {{ $fmt($e->data[$k] ?? 0, $f['type']) }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        @endif

        <div class="bot-footer-sig mt-8" style="display:flex; gap:3rem; margin-top:40px;">
            <div style="flex:1; border-top:1px solid #000; padding-top:6px; font-size:11px;">Prepared by (Name & Signature)</div>
            <div style="flex:1; border-top:1px solid #000; padding-top:6px; font-size:11px;">Reviewed by Director (Name & Signature)</div>
            <div style="flex:1; border-top:1px solid #000; padding-top:6px; font-size:11px;">Date</div>
        </div>
        <p class="text-center text-gray-400 mt-4" style="font-size:10px;">Generated by FedhaDesk · {{ now()->format('d M Y H:i') }} · Return status: {{ strtoupper($botReturn->status) }}</p>
    </div>
</div>

<style>
    @@media print {
        .sidebar, .topbar, .no-print, .page-header, .bg-sidebar, footer { display: none !important; }
        .main-content { margin-left: 0 !important; width: 100% !important; }
        body { background: #fff !important; }
        .bot-print-sheet { border: none !important; box-shadow: none !important; }
        .kade-table { font-size: 11px; }
    }
</style>
@endsection