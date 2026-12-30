@extends('layouts.app')

@section('title', 'FIU Submission - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-bank"></i>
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
                    <i class="ph ph-file-csv"></i> Download FIU Submission File
                </a>
            </div>
        </form>
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6 no-print">
    <x-stat-card icon="ph-money-wavy" label="CTR Records" value="{{ $ctrCount }}" hint2="Large cash transactions" />
    <x-stat-card icon="ph-warning" label="STR Records" value="{{ $strCount }}" hint2="Suspicious transactions" />
    <x-stat-card icon="ph-files" label="All Records" value="{{ $ctrCount + $strCount }}" hint2="Large and suspicious" />
    <x-stat-card icon="ph-gauge" label="Reporting Threshold" value="TZS {{ number_format($threshold) }}" hint2="Cash above this is reported" />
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