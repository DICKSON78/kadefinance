@extends('layouts.app')

@section('title', 'Loan Classification Return - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-scales"></i>
        </div>
        <div>
            <h1>Loan Classification &amp; Provisioning Return</h1>
            <p class="subtitle">Bank of Tanzania return — classification by days past due with required provisions</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-end gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="kade-label">As at Date</label>
                <x-form.input type="date" name="as_of" value="{{ $asOf }}" />
            </div>
        </form>
        <div class="flex gap-2 ml-auto">
            <a href="{{ route('compliance.classification', ['as_of' => $asOf]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
            <a href="{{ route('compliance.classification', ['view' => 'csv', 'as_of' => $asOf]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
            <a href="{{ route('compliance.classification', ['view' => 'pdf', 'as_of' => $asOf]) }}" data-look="pdf" data-look-url="{{ route('compliance.classification', ['view' => 'pdf', 'as_of' => $asOf]) }}" data-look-name="Loan classification" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> BOT PDF</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution?->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Loan Classification &amp; Provisioning Return — As at {{ \Carbon\Carbon::parse($asOf)->format('d M Y') }}</p>
            <p style="margin:0; font-size:12px; color:#4b5563;">BOT Licence: {{ $institution?->bot_license_no ?? '—' }} @if($institution?->tin_no) | TIN: {{ $institution?->tin_no }} @endif</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Classification Summary — {{ \Carbon\Carbon::parse($asOf)->format('d M Y') }}</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Classification</th>
                    <th class="text-right">Number of Loans</th>
                    <th class="text-right">Principal owed (TZS)</th>
                    <th class="text-right">Provision Rate</th>
                    <th class="text-right">Provision (TZS)</th>
                    <th class="text-right">Net of provision (TZS)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($return['rows'] as $row)
                <tr class="{{ $row[0] === 'TOTAL' ? 'font-bold' : '' }}" style="{{ $row[0] === 'TOTAL' ? 'background:#f8fafc;' : '' }}">
                    <td>{{ $row[0] }}</td>
                    <td class="text-right">{{ $row[1] }}</td>
                    <td class="text-right">{{ $row[2] }}</td>
                    <td class="text-right">{{ $row[3] }}</td>
                    <td class="text-right">{{ $row[4] }}</td>
                    <td class="text-right">{{ $row[5] }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-body border-t border-gray-200">
        <p class="text-sm text-gray-600">
            <span class="font-semibold" style="color:#4E5186;">Non-performing ({{ $return['nplFrom'] }} and worse):</span> TZS {{ number_format($return['npl']) }}
            &nbsp;·&nbsp; <span class="font-semibold" style="color:#4E5186;">NPL Ratio:</span> {{ number_format($return['nplRatio'] * 100, 2) }}%
        </p>
    </div>
</div>
@endsection