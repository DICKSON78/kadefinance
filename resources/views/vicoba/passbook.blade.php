@extends('layouts.app')

@section('title', 'Passbook - ' . $member->client->full_name)

@section('content')
@php
    $group = $member->group;
    $shareValue = (float) $group->config['share_value'];
    $sharesCount = $shareValue > 0 ? rtrim(rtrim(number_format((float) $member->share_capital / $shareValue, 1), '0'), '.') : 0;
    $owed = (float) $book['loans']->where('status', 'Open')->sum('balance');
    $fined = (float) $book['fines']->where('status', 'Open')->sum(fn ($fine) => $fine->owed());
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
        @if(count($book['cycles']) > 1)<form method="GET"><x-form.select name="cycle" aria-label="Cycle">@foreach($book['cycles'] as $one)<option value="{{ $one }}" @selected($one === $book['cycle'])>Cycle {{ $one }}</option>@endforeach</x-form.select></form>@endif
        <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</button>
        <a href="{{ route('vicoba.certificate', $member->id) }}" data-look="pdf" data-look-url="{{ route('vicoba.certificate', [$member->id, 'view' => 'pdf']) }}" data-look-name="Share certificate of {{ $member->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-medal"></i> Share Certificate</a>
    </div>
</div>

<x-hero :of="$member" :title="$member->client->full_name" over="Member" :status="$member->is_active ? 'Active' : 'Left'" :tone="$member->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $member->member_no], ['ph-users-three', $group->name], ['ph-phone', $member->client->phone]]" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-coins" label="Total Shares" value="{{ $sharesCount }} shares" hint2="Bought by this member" />
    <x-stat-card icon="ph-piggy-bank" label="Share Capital"  :value="'TZS '.number_format($member->share_capital)" :hint2="$price < 1 ? 'Worth '.number_format($member->share_capital * $price).' after a loss' : 'Money for those shares'" />
    <x-stat-card icon="ph-first-aid-kit" label="Social Fund Paid" value="TZS {{ number_format($member->social_fund, 2) }}" hint2="For help to members" />
    <x-stat-card icon="ph-file-text" label="Owes the group"  :value="'TZS '.number_format($owed + $fined)" :hint2="$fined > 0 ? 'Of it fines '.number_format($fined) : 'Still to be paid'" />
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
                @forelse ($book['loans'] as $loan)
                <tr>
                    <td class="font-semibold" style="color:#4E5186;"><a href="{{ route('vicoba.loans.show', $loan) }}" class="hover:underline">{{ $loan->loan_no }}</a></td>
                    <td>{{ $loan->disbursed_at?->format('d/m/Y') }}</td>
                    <td class="text-right">{{ number_format($loan->principal, 2) }}</td>
                    <td class="text-right">{{ number_format($loan->interest_amount, 2) }}</td>
                    <td class="text-right">{{ number_format($loan->weekly_installment, 2) }}</td>
                    <td class="text-right text-green-700">{{ number_format($loan->repayments->sum('amount'), 2) }}</td>
                    <td class="text-right {{ (float) $loan->balance > 0 ? 'text-red-600 font-semibold' : '' }}">{{ number_format($loan->balance, 2) }}</td>
                    <td class="text-right {{ $loan->arrears > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">{{ number_format($loan->arrears, 2) }}</td>
                    <td>
                        <span class="text-xs px-2 py-1 rounded-full {{ $loan->status === 'Open' ? 'bg-amber-100 text-amber-700' : 'bg-green-100 text-green-700' }}">{{ str_replace('_', ' ', $loan->status) }}</span>
                    </td>
                </tr>
                @empty
                <tr><td colspan="9" class="text-center py-8 text-gray-400">No internal loans taken yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card mb-6">
    <div class="print-header no-print"><div style="text-align:center; margin:0 0 12px;"><h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution->name }}</h1><p style="margin:2px 0; font-size:13px;">VICOBA Member Passbook — {{ $member->client->full_name }}</p><p style="margin:0; font-size:12px; color:#4b5563;">{{ $group->name }} ({{ $group->code }}) · {{ $member->member_no }}</p></div></div>
    <div class="card-header"><h3 class="text-lg font-semibold text-gray-900">Cycle {{ $book['cycle'] }}</h3><span class="text-xs text-gray-500">At meetings and between them</span></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Date</th><th>What</th><th class="text-right">Paid in</th><th class="text-right">Received</th><th class="text-right">Shares after it</th></tr></thead><tbody>
        @forelse($book['rows'] as $row)<tr><td>{{ $row['day']->format('d M Y') }}</td><td>{{ str_replace(':name', (string) $row['name'], $row['what']) }}@if($row['note'])<span class="block text-xs text-gray-500">{{ $row['note'] }}</span>@endif</td><td class="text-right tabular-nums">{{ $row['in'] > 0 ? number_format($row['in']) : '' }}</td><td class="text-right tabular-nums">{{ $row['out'] > 0 ? number_format($row['out']) : '' }}</td><td class="text-right tabular-nums">{{ number_format($row['shares']) }}</td></tr>
        @empty<tr><td colspan="5" class="text-center py-8 text-gray-500">Nothing was written in this cycle.</td></tr>@endforelse</tbody>
        <tfoot><tr class="font-semibold"><td colspan="2">Total</td><td class="text-right tabular-nums">{{ number_format($book['totals']['in']) }}</td><td class="text-right tabular-nums">{{ number_format($book['totals']['out']) }}</td><td></td></tr></tfoot></table></div>
    @if($book['shareOut'])<p class="px-5 py-4 text-sm border-t border-gray-100">The cycle ended on {{ $book['shareOut']->shareOut->shared_on->format('d M Y') }}: shares of TZS {{ number_format($book['shareOut']->shares) }}, {{ $book['shareOut']->profit < 0 ? 'a loss' : 'a profit' }} of TZS {{ number_format(abs((float) $book['shareOut']->profit)) }}, and TZS {{ number_format((float) $book['shareOut']->paid + (float) $book['shareOut']->social) }} was paid.</p>@endif
</div>
@if($book['fines']->isNotEmpty())<section class="card p-5"><h3 class="font-semibold mb-3">Fines</h3><ul class="space-y-2 text-sm">@foreach($book['fines'] as $fine)<li class="soft-row"><span>{{ $fine->reason }}<span class="block text-xs font-normal text-gray-500">{{ $fine->fined_on->format('d M Y') }}, TZS {{ number_format($fine->amount) }}</span></span><span>{{ $fine->status === 'Open' ? 'Owes '.number_format($fine->owed()) : ($fine->status === 'Paid' ? 'Paid' : 'Let go') }}</span></li>@endforeach</ul></section>@endif
@endsection
