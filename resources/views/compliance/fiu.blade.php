@extends('layouts.app')

@section('title', 'FIU Submission - KADEFinance')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-landmark"></i>
        </div>
        <div>
            <h1>FIU Submission</h1>
            <p class="subtitle">Consolidated Currency &amp; Suspicious Transaction Report — Anti-Money Laundering Act No. 9 of 2021</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body">
        <form method="GET" action="{{ route('compliance.fiu') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="kade-label">Period From</label>
                <x-form.input type="date" name="from" value="{{ $from }}" />
            </div>
            <div>
                <label class="kade-label">Period To</label>
                <x-form.input type="date" name="to" value="{{ $to }}" />
            </div>
            <button type="submit" class="kade-btn kade-btn-outline">Apply</button>
            <div class="ml-auto">
                <a href="{{ route('compliance.fiu_export', ['from' => $from, 'to' => $to]) }}" class="kade-btn kade-btn-primary">
                    <i class="fas fa-file-csv"></i> Download FIU Submission File
                </a>
            </div>
        </form>
    </div>
</div>

<div class="grid grid-cols-3 gap-4 mb-6 no-print">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(220,38,38,0.1);"><i class="fas fa-money-bill-wave" style="color:#dc2626;"></i></div>
        <div>
            <p class="stat-label">CTR Records</p>
            <p class="stat-value">{{ $ctrCount }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(217,119,6,0.1);"><i class="fas fa-triangle-exclamation" style="color:#d97706;"></i></div>
        <div>
            <p class="stat-label">STR Records</p>
            <p class="stat-value">{{ $strCount }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-registered" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Reporting Threshold</p>
            <p class="stat-value">TZS {{ number_format($threshold) }}</p>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Submission File Format</h3>
    </div>
    <div class="card-body text-sm text-gray-600 space-y-2">
        <p>The FIU export produces a single comma-separated file with an institution header block followed by two sections:</p>
        <ul class="list-disc ml-6 space-y-1">
            <li><strong>Header</strong> — institution name, TIN, BOT licence, MFI tier, period and generation timestamp.</li>
            <li><strong>CTR section</strong> — all cash transactions at or above TZS {{ number_format($threshold) }} (auto-sourced from loan repayments and savings deposits/withdrawals).</li>
            <li><strong>STR section</strong> — all suspicious transaction reports logged against this institution for the period.</li>
        </ul>
    </div>
</div>
@endsection