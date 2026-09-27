@extends('layouts.app')

@section('title', 'Credit Reference Bureau Export - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-file-contract"></i>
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
            <a href="javascript:window.print()" class="kade-btn kade-btn-outline"><i class="fas fa-print"></i> Print</a>
            <a href="{{ route('compliance.crb_export') }}" class="kade-btn kade-btn-primary"><i class="fas fa-file-csv"></i> Export CRB Data File</a>
        </div>
    </div>
</div>

<div class="grid grid-cols-3 gap-4 mb-6 no-print">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(5,150,105,0.1);"><i class="fas fa-check-circle" style="color:#059669;"></i></div>
        <div>
            <p class="stat-label">Consented Borrowers</p>
            <p class="stat-value">{{ $consented }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(107,114,128,0.1);"><i class="fas fa-minus-circle" style="color:#6b7280;"></i></div>
        <div>
            <p class="stat-label">Excluded (no consent)</p>
            <p class="stat-value">{{ $excluded }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-table-list" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Records to Report</p>
            <p class="stat-value">{{ count($borrowers) }}</p>
        </div>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#800020; margin:0;">{{ $institution?->name }}</h1>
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