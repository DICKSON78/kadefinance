@extends('layouts.app')

@section('title', 'Passbook - ' . $member->client->full_name)

@section('content')
@php
    $group = $member->group;
    $items = $member->meetingItems->sortByDesc(fn ($i) => $i->meeting->meeting_date);
    $disb = $member->meetingItems->sum('loan_disbursed');
    $repay = $member->meetingItems->sum('loan_repayment');
    $shareValue = (float) $group->config['share_value'];
    $sharesCount = $shareValue > 0 ? rtrim(rtrim(number_format((float) $member->share_capital / $shareValue, 1), '0'), '.') : 0;
    $fines = $member->fines()->latest('fined_on')->get();
    $moves = \App\Models\VicobaShareMove::where('member_id', $member->id)->orWhere('to_member_id', $member->id)->with(['member.client', 'receiver.client'])->latest('id')->get();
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
        <a href="{{ route('vicoba.certificate', $member->id) }}" data-look="pdf" data-look-url="{{ route('vicoba.certificate', [$member->id, 'view' => 'pdf']) }}" data-look-name="Share certificate of {{ $member->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-medal"></i> Share Certificate</a>
    </div>
</div>

<x-hero :of="$member" :title="$member->client->full_name" over="Member" :status="$member->is_active ? 'Active' : 'Left'" :tone="$member->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $member->member_no], ['ph-users-three', $group->name], ['ph-phone', $member->client->phone]]" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-coins" label="Total Shares" value="{{ $sharesCount }} shares" hint2="Bought by this member" />
    <x-stat-card icon="ph-piggy-bank" label="Share Capital" value="TZS {{ number_format($member->share_capital, 2) }}" hint2="Money for those shares" />
    <x-stat-card icon="ph-first-aid-kit" label="Social Fund Paid" value="TZS {{ number_format($member->social_fund, 2) }}" hint2="For help to members" />
    <x-stat-card icon="ph-file-text" label="Internal Loan Balance" value="TZS {{ number_format($member->loanBalance, 2) }}" hint2="Still to be paid" />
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
                    <td class="font-semibold" style="color:#4E5186;">{{ $loan->loan_no }}</td>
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

@if($moves->isNotEmpty() || $fines->isNotEmpty())
<div class="grid lg:grid-cols-2 gap-6 mb-6">
    <section class="card p-5"><h3 class="font-semibold mb-3">Shares moved between meetings</h3><ul class="space-y-2 text-sm">@forelse($moves as $move)<li class="soft-row"><span>{{ match (true) { $move->type === 'Withdrawn' => 'Paid back', $move->type === 'Used' => 'Used for debts', $move->member_id === $member->id => 'Given to '.$move->receiver?->name, default => 'Received from '.$move->member?->name } }}<span class="block text-xs font-normal text-gray-500">{{ $move->moved_on->format('d M Y') }}</span></span><span class="tabular-nums">{{ $move->to_member_id === $member->id ? '+' : '-' }}{{ number_format($move->amount) }}</span></li>@empty<li class="text-gray-500">None.</li>@endforelse</ul></section>
    <section class="card p-5"><h3 class="font-semibold mb-3">Fines</h3><ul class="space-y-2 text-sm">@forelse($fines as $fine)<li class="soft-row"><span>{{ $fine->reason }}<span class="block text-xs font-normal text-gray-500">{{ $fine->fined_on->format('d M Y') }}, TZS {{ number_format($fine->amount) }}</span></span><span>{{ $fine->status === 'Open' ? 'Owes '.number_format($fine->owed()) : ($fine->status === 'Paid' ? 'Paid' : 'Let go') }}</span></li>@empty<li class="text-gray-500">None.</li>@endforelse</ul></section>
</div>
@endif

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution->name }}</h1>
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
                    <td class="font-semibold" style="color:#4E5186;">{{ $it->meeting->meeting_no }}</td>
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
                <tr>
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