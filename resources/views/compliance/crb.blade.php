@extends('layouts.app')

@section('title', 'Credit Reference Bureau Export - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-file-text"></i>
        </div>
        <div>
            <h1>CRB Credit Information</h1>
            <p class="subtitle">Borrower credit data for Credit Reference Bureau reporting — BOT Reg 38(3)</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-end gap-3">
        <div class="flex gap-2 ml-auto">
            <a href="javascript:window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
            <a href="{{ route('compliance.crb_export') }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-csv"></i> Export CRB Data File</a>
        </div>
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6 no-print">
    <x-stat-card icon="ph-check-circle" label="Consented Borrowers" value="{{ $consented }}" hint2="Can be sent to the bureau" />
    <x-stat-card icon="ph-minus-circle" label="Excluded (no consent)" value="{{ $excluded }}" hint2="They did not agree" />
    <x-stat-card icon="ph-table" label="Records to Report" value="{{ count($borrowers) }}" hint2="In this file" />
    <x-stat-card icon="ph-percent" label="Gave consent" value="{{ $consented + $excluded > 0 ? round($consented / ($consented + $excluded) * 100) : 0 }}%" hint2="Of all borrowers here" />
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution?->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Credit Information Report — {{ now()->format('d M Y') }}</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Borrowers (consented)</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Client</th>
                    <th>ID Type / No.</th>
                    <th>Loan</th>
                    <th>Status</th>
                    <th class="text-right">Disbursed (TZS)</th>
                    <th class="text-right">Outstanding (TZS)</th>
                    <th class="text-right">Arrears (days)</th>
                    <th>Consent Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($borrowers as $b)
                <tr>
                    <td class="font-medium">{{ $b[1] }}</td>
                    <td>{{ $b[4] }} {{ $b[5] }}</td>
                    <td>{{ $b[12] }}</td>
                    <td>{{ $b[14] }}</td>
                    <td class="text-right">{{ $b[16] }}</td>
                    <td class="text-right font-semibold">{{ $b[18] }}</td>
                    <td class="text-right">{{ $b[19] }}</td>
                    <td>{{ $b[10] }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-8 text-gray-400">
                        No consented borrowers with active loans. Check the client PEP &amp; consent (Reg 38) fields.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection