@extends('layouts.app')

@section('title', 'Quarterly Statistical Return - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-columns"></i>
        </div>
        <div>
            <h1>Quarterly Statistical Return</h1>
            <p class="subtitle">Bank of Tanzania quarterly supervisory return — portfolio, clients, savings &amp; rates</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-end gap-3">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="kade-label">Year</label>
                <x-form.select name="year">
                    @foreach (range(now()->year, now()->year - 3) as $y)
                        <option value="{{ $y }}" {{ $year == $y ? 'selected' : '' }}>{{ $y }}</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Quarter</label>
                <x-form.select name="quarter">
                    @foreach (['Q1' => 'Q1 (Jan–Mar)', 'Q2' => 'Q2 (Apr–Jun)', 'Q3' => 'Q3 (Jul–Sep)', 'Q4' => 'Q4 (Oct–Dec)'] as $k => $v)
                        <option value="{{ $k }}" {{ $qtr == $k ? 'selected' : '' }}>{{ $v }}</option>
                    @endforeach
                </x-form.select>
            </div>
        </form>
        <div class="flex gap-2 ml-auto">
            <a href="{{ route('compliance.statistical', ['year' => $year, 'quarter' => $qtr]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
            <a href="{{ route('compliance.statistical', ['view' => 'csv', 'year' => $year, 'quarter' => $qtr]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
            <a href="{{ route('compliance.statistical', ['view' => 'pdf', 'year' => $year, 'quarter' => $qtr]) }}" data-look="pdf" data-look-url="{{ route('compliance.statistical', ['view' => 'pdf', 'year' => $year, 'quarter' => $qtr]) }}" data-look-name="Statistical return" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> BOT PDF</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution?->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Quarterly Statistical Return — {{ $data['periodStart']->format('M Y') }} to {{ $data['periodEnd']->format('M Y') }} ({{ $qtr }} {{ $year }})</p>
            <p style="margin:0; font-size:12px; color:#4b5563;">BOT Licence: {{ $institution?->bot_license_no ?? '—' }} @if($institution?->tin_no) | TIN: {{ $institution?->tin_no }} @endif</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Indicators</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <tbody>
                @foreach ($data['metrics'] as $label => $value)
                <tr>
                    <td class="font-medium text-gray-700">{{ $label }}</td>
                    <td class="text-right font-semibold text-gray-900 w-56">{{ $value }}</td>
                </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection