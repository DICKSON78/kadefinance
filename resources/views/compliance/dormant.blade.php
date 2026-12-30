@extends('layouts.app')

@section('title', 'Dormant Accounts - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-moon"></i>
        </div>
        <div>
            <h1>Dormant Savings Accounts</h1>
            <p class="subtitle">Inactive accounts for CDD follow-up &amp; escheatment readiness</p>
        </div>
    </div>
</div>

<x-stat-cards :cards="$cards" />

<div class="card mb-6 no-print">
    <div class="card-body flex flex-wrap items-end gap-3">
        <form method="GET" class="flex items-end gap-3">
            <div>
                <label class="kade-label">Inactive for (days)</label>
                <x-form.input type="number" name="days" min="30" value="{{ $days }}" />
            </div>
            <div>
                <label class="kade-label">Last Activity Before</label>
                <x-form.input type="date" disabled value="{{ now()->subDays($days)->format('Y-m-d') }}" />
            </div>
        </form>
        <div class="flex gap-2 ml-auto">
            <a href="{{ route('compliance.dormant', ['days' => $days]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
            <a href="{{ route('compliance.dormant', ['view' => 'csv', 'days' => $days]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-csv"></i> CSV</a>
        </div>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution?->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Dormant Accounts Register — inactive more than {{ $days }} days (as at {{ now()->format('d M Y') }})</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Dormant Accounts — {{ $days }} days</h3>
        <span class="text-xs text-gray-400">{{ $accounts->count() }} accounts</span>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Account No.</th>
                    <th>Client</th>
                    <th>Product</th>
                    <th>Status</th>
                    <th class="text-right">Balance (TZS)</th>
                    <th>Last Activity</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($accounts as $a)
                <tr>
                    <td class="font-semibold">{{ $a->account_no }}</td>
                    <td class="font-medium">{{ $a->client?->full_name ?? '—' }}</td>
                    <td>{{ $a->product?->name ?? '—' }}</td>
                    <td><span class="text-xs px-2 py-1 rounded-full" style="background:#f3f4f6;color:#6b7280;">{{ $a->status }}</span></td>
                    <td class="text-right font-semibold">TZS {{ number_format($a->balance, 2) }}</td>
                    <td>{{ \Carbon\Carbon::parse($a->last_activity ?? $a->opened_at)->format('d/m/Y') }}</td>
                </tr>
                @empty
                <tr>
                    <td colspan="6" class="text-center py-8 text-gray-400">No dormant accounts found for this period.</td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection