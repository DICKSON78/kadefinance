@extends('layouts.app')

@section('title', 'Lending Rates Return - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-percent"></i>
        </div>
        <div>
            <h1>Lending Rates Return</h1>
            <p class="subtitle">Effective lending rates by product — pricing transparency</p>
        </div>
    </div>
</div>

<div class="card mb-6 no-print">
    <div class="card-body flex gap-2 ml-auto justify-end">
        <a href="{{ route('compliance.rates') }}" class="kade-btn kade-btn-outline"><i class="fas fa-print"></i> Print</a>
        <a href="{{ route('compliance.rates', ['view' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="fas fa-file-csv"></i> CSV</a>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#800020; margin:0;">{{ $institution?->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Lending Rates by Product — As at {{ now()->format('d M Y') }}</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Interest Rate Schedule</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th>Interest Rate</th>
                    <th class="text-right">Loans</th>
                    <th class="text-right">Active Portfolio (TZS)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($products as $p)
                <tr>
                    <td class="font-semibold">{{ $p['name'] }}</td>
                    <td>{{ $p['rate'] }}</td>
                    <td class="text-right">{{ number_format($p['products_count']) }}</td>
                    <td class="text-right">TZS {{ number_format($p['portfolio']) }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-8 text-gray-400">No loan products configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection