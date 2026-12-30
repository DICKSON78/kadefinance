@extends('layouts.app')

@section('title', 'CTR Register - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-money-wavy"></i>
        </div>
        <div>
            <h1>Currency Transaction Register</h1>
            <p class="subtitle">Cash transactions at or above the reporting threshold — Anti-Money Laundering Act 2021</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-end gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="kade-label">From</label>
                <x-form.input type="date" name="from" value="{{ $from }}" />
            </div>
            <div>
                <label class="kade-label">To</label>
                <x-form.input type="date" name="to" value="{{ $to }}" />
            </div>
        </form>
        <div class="flex gap-2 ml-auto">
            <a href="{{ route('compliance.ctr', ['from' => $from, 'to' => $to]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
            <a href="{{ route('compliance.ctr', ['view' => 'csv', 'from' => $from, 'to' => $to]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-csv"></i> Export CSR/Register</a>
        </div>
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6 no-print">
    <x-stat-card icon="ph-gauge" label="Reporting Threshold" value="TZS {{ number_format($threshold) }}" hint2="Cash above this is reported" />
    <x-stat-card icon="ph-list-bullets" label="Transactions Captured" value="{{ count($rows) }}" hint2="Above the threshold" />
    <x-stat-card icon="ph-coins" label="Total Reported Value" value="TZS {{ number_format(collect($rows)->sum(fn ($r) => (float) str_replace(',', '', $r[4]))) }}" hint2="All of them together" />
    <x-stat-card icon="ph-trend-up" label="Largest One" value="TZS {{ number_format((float) collect($rows)->max(fn ($r) => (float) str_replace(',', '', $r[4]))) }}" hint2="Highest single amount" />
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution?->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Currency Transaction Register — {{ $from }} to {{ $to }}</p>
            <p style="margin:0; font-size:12px; color:#4b5563;">Threshold: TZS {{ number_format($threshold) }} | AML Act No. 9 of 2021</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Register</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Client / Customer</th>
                    <th>Transaction Type</th>
                    <th>Method</th>
                    <th class="text-right">Amount (TZS)</th>
                    <th>Reference</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                <tr>
                    <td>{{ $row[0] }}</td>
                    <td class="font-medium">{{ $row[1] }}</td>
                    <td>{{ $row[2] }}</td>
                    <td>{{ $row[3] }}</td>
                    <td class="text-right font-semibold">TZS {{ $row[4] }}</td>
                    <td>{{ $row[5] }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-8 text-gray-400">No transactions at or above the threshold in this period.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection