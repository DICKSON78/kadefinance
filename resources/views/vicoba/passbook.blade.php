@extends('layouts.app')

@section('title', 'Passbook - ' . $member->client->full_name)

@section('content')
@php
    $group = $member->group;
    $items = $member->meetingItems->sortByDesc(fn ($i) => $i->meeting->meeting_date);
    $disb = $member->meetingItems->sum('loan_disbursed');
    $repay = $member->meetingItems->sum('loan_repayment');
    $sharesCount = (int) ($member->meetingItems->sum('shares'));
    $sharesTotal = $member->meetingItems->sum('share_amount');
@endphp
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group, 'vicobaMember' => $member])
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-book-open"></i>
        </div>
        <div>
            <h1>Member Passbook</h1>
            <p class="subtitle">{{ $member->client->full_name }} — {{ $member->member_no }} · {{ $group->name }}</p>
        </div>
    </div>
    <div class="flex gap-2 no-print">
        <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button>
        <a href="{{ route('vicoba.certificate', $member->id) }}" target="_blank" class="kade-btn kade-btn-primary"><i class="ph ph-medal"></i> Share Certificate</a>
    </div>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-coins" label="Total Shares" value="{{ $sharesCount }} shares" />
    <x-stat-card icon="ph-piggy-bank" label="Share Capital" value="TZS {{ number_format($member->share_capital, 2) }}" />
    <x-stat-card icon="ph-first-aid-kit" label="Social Fund Paid" value="TZS {{ number_format($member->social_fund, 2) }}" />
    <x-stat-card icon="ph-file-text" label="Internal Loan Balance" value="TZS {{ number_format(max(0, $disb - $repay), 2) }}" />
</div>

<div class="card mb-6">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Internal Loan Accounts</h3>
        <span class="text-xs text-gray-400">Scheduled repayments &amp; arrears</span>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Loan No</th>
                    <th>Disbursed</th>
                    <th class="text-right">Principal</th>
                    <th class="text-right">Interest</th>
                    <th class="text-right">Installment / wk</th>
                    <th class="text-right">Paid</th>
                    <th class="text-right">Balance</th>
                    <th class="text-right">Arrears</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($member->loans()->orderByDesc('id')->get() as $loan)
                <tr>
                    <td class="font-semibold" style="color:#2F5D5B;">{{ $loan->loan_no }}</td>
                    <td>{{ $loan->disbursed_at?->format('d/m/Y') }}</td>
                    <td class="text-right">{{ number_format($loan->principal, 2) }}</td>
                    <td class="text-right">{{ number_format($loan->interest_amount, 2) }}</td>
                    <td class="text-right">{{ number_format($loan->weekly_installment, 2) }}</td>
                    <td class="text-right text-green-700">{{ number_format($loan->repayments->sum('amount'), 2) }}</td>
                    <td class="text-right {{ (float) $loan->balance > 0 ? 'text-red-600 font-semibold' : '' }}">{{ number_format($loan->balance, 2) }}</td>
                    <td class="text-right {{ $loan->arrears > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">{{ number_format($loan->arrears, 2) }}</td>
                    <td>
                        <span class="text-xs px-2 py-1 rounded-full {{ $loan->status === 'Open' ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700' }}">{{ $loan->status }}</span>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center py-8 text-gray-400">No internal loans taken yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#2F5D5B; margin:0;">{{ $institution->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">VICOBA Member Passbook — {{ $member->client->full_name }}</p>
            <p style="margin:0; font-size:12px; color:#4b5563;">{{ $group->name }} ({{ $group->code }}) · {{ $member->member_no }}</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Meeting Transactions</h3>
        <span class="text-xs text-gray-400">Joined {{ $member->joined_at?->format('d M Y') }}</span>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Meeting</th>
                    <th>Date</th>
                    <th class="text-right">Shares</th>
                    <th class="text-right">Share TZS</th>
                    <th class="text-right">Social TZS</th>
                    <th class="text-right">Fine TZS</th>
                    <th class="text-right">Loan In TZS</th>
                    <th class="text-right">Loan Repaid TZS</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($items as $it)
                <tr>
                    <td class="font-semibold" style="color:#2F5D5B;">{{ $it->meeting->meeting_no }}</td>
                    <td>{{ $it->meeting->meeting_date->format('d/m/Y') }}</td>
                    <td class="text-right">{{ $it->shares }}</td>
                    <td class="text-right">{{ number_format($it->share_amount, 2) }}</td>
                    <td class="text-right">{{ number_format($it->social_fund, 2) }}</td>
                    <td class="text-right">{{ number_format($it->fine, 2) }}</td>
                    <td class="text-right {{ $it->loan_disbursed > 0 ? 'text-red-600 font-semibold' : '' }}">{{ number_format($it->loan_disbursed, 2) }}</td>
                    <td class="text-right {{ $it->loan_repayment > 0 ? 'text-green-600 font-semibold' : '' }}">{{ number_format($it->loan_repayment, 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center py-8 text-gray-400">No transactions yet.</td></tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr class="font-bold" style="background:#f8fafc;">
                    <td colspan="3">Cumulative</td>
                    <td class="text-right">TZS {{ number_format($sharesTotal, 2) }}</td>
                    <td class="text-right">TZS {{ number_format($member->social_fund, 2) }}</td>
                    <td class="text-right">{{ number_format($member->meetingItems->sum('fine'), 2) }}</td>
                    <td class="text-right">TZS {{ number_format($disb, 2) }}</td>
                    <td class="text-right">TZS {{ number_format($repay, 2) }}</td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
@endsection