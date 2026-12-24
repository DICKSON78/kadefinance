@extends('layouts.app')

@section('title', 'Share-Out — ' . $group->name)

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-hand-heart"></i>
        </div>
        <div>
            <h1>Cycle Close — Share-Out</h1>
            <p class="subtitle">{{ $group->name }} · {{ $group->code }} · Cycle {{ $group->cycle_number }}</p>
        </div>
    </div>
    <div class="flex gap-2 no-print">
        <a href="{{ route('vicoba.show', $group->id) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    </div>
</div>

@if ($outstandingLoans > 0)
<div class="card mb-6" style="border-color:#fecaca; background:#fef2f2;">
    <div class="card-body text-red-700">
        <p class="font-semibold"><i class="ph ph-warning"></i> Cycle cannot be closed yet</p>
        <p class="text-sm mt-1">Internal loans of <strong>TZS {{ number_format($outstandingLoans) }}</strong> are still outstanding.
        Record the remaining loan repayments at a meeting before running the share-out.</p>
    </div>
</div>
@endif

<div class="grid grid-cols-2 md:grid-cols-3 gap-4 mb-6 no-print">
    <x-stat-card icon="ph-piggy-bank" label="Share Capital to Return" value="TZS {{ number_format($totalShares) }}" />
    <x-stat-card icon="ph-chart-line-up" label="Retained Surplus" value="TZS {{ number_format($surplus) }}" />
    <x-stat-card icon="ph-coins" label="Total Payout" value="TZS {{ number_format($totalShares + $surplus) }}" />
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#2F5D5B; margin:0;">{{ $group->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">Share-Out Register — Cycle {{ $group->cycle_number }} · {{ now()->format('d M Y') }}</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Share-Out Register</h3>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Member No</th>
                    <th>Member</th>
                    <th class="text-right">Shares (TZS)</th>
                    <th class="text-right">Outstanding Loan (TZS)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($members as $row)
                <tr>
                    <td class="font-semibold" style="color:#2F5D5B;">{{ $row['member_no'] }}</td>
                    <td class="font-medium">{{ $row['name'] }}</td>
                    <td class="text-right">TZS {{ number_format($row['shares'], 2) }}</td>
                    <td class="text-right {{ $row['outstanding_loan'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">TZS {{ number_format($row['outstanding_loan'], 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="4" class="text-center py-8 text-gray-400">No members with share capital.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="border-t border-gray-200 font-semibold">
                    <td colspan="2" class="text-right">Total Share Capital</td>
                    <td class="text-right">TZS {{ number_format($totalShares, 2) }}</td>
                    <td></td>
                </tr>
                <tr class="font-semibold">
                    <td colspan="2" class="text-right" style="color:#6E72A8;">Retained Surplus</td>
                    <td class="text-right" style="color:#6E72A8;">TZS {{ number_format($surplus, 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <div class="card-body border-t border-gray-200 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-gray-500">Posting shares out resets member share capital to zero and starts a fresh cycle. This is irreversible.</p>
        <div class="flex gap-2 no-print">
            <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button>
            @if ($outstandingLoans == 0)
            <form method="POST" action="{{ route('vicoba.shareout.execute', $group->id) }}"
                  data-confirm="Close cycle {{ $group->cycle_number }} and pay out TZS {{ number_format($totalShares + $surplus) }} to members? This is irreversible.">
                @csrf
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-hand-heart"></i> Confirm Share-Out</button>
            </form>
            @else
            <button type="button" class="kade-btn kade-btn-primary" disabled>Confirm Share-Out</button>
            @endif
        </div>
    </div>
</div>
@endsection