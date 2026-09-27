@extends(request('view') === 'pdf' ? 'layouts.plain' : 'layouts.app')

@section('title', $group->name . ' - VICOBA Cycle Report')

@section('content')
@unless(request('view') === 'pdf')
    @include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])
@endunless

@php
    $cf = $group->config;
    $fmt = fn ($v) => number_format((float) $v, 2);
@endphp
<div class="page-header no-print">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-chart-bar"></i>
        </div>
        <div>
            <h1>VICOBA Cycle Report</h1>
            <p class="subtitle">Cycle #{{ $group->cycle_number }} — {{ $group->name }} ({{ $group->code }})</p>
        </div>
    </div>
    <div class="flex gap-2 no-print">
        <a href="{{ route('vicoba.reports', [$group->id, 'view' => 'pdf']) }}" target="_blank" class="kade-btn kade-btn-primary"><i class="fas fa-file-pdf"></i> PDF</a>
        <a href="{{ route('vicoba.show', $group->id) }}" class="kade-btn kade-btn-outline"><i class="fas fa-arrow-left"></i> Back</a>
    </div>
</div>

{{-- Print header --}}
<div class="print-header" style="text-align:center; margin-bottom:16px;">
    <h1 style="font-size:20px; color:#800020; margin:0;">{{ $institution->name }}</h1>
    <p style="margin:2px 0; font-size:14px;">VICOBA Cycle Report — {{ $group->name }} ({{ $group->code }})</p>
    <p style="margin:0; font-size:12px; color:#4b5563;">Cycle #{{ $group->cycle_number }} · {{ $group->config['meeting_day'] }} meetings · Generated {{ now()->format('d M Y') }}</p>
</div>

{{-- Summary --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-users" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">{{ $summary['active_members'] }} / {{ $summary['members'] }} Active Members</p>
            <p class="stat-value">{{ $summary['meetings'] }} Meetings</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(22,163,74,0.1);"><i class="fas fa-piggy-bank" style="color:#16a34a;"></i></div>
        <div>
            <p class="stat-label">Shares Collected</p>
            <p class="stat-value">TZS {{ $fmt($summary['shares']) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(59,130,246,0.1);"><i class="fas fa-coins" style="color:#3b82f6;"></i></div>
        <div>
            <p class="stat-label">Loans Disbursed / Repaid</p>
            <p class="stat-value">TZS {{ $fmt($summary['disbursed']) }}</p>
            <p class="stat-sub">TZS {{ $fmt($summary['repayments']) }} repaid</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(220,38,38,0.1);"><i class="fas fa-file-invoice" style="color:#dc2626;"></i></div>
        <div>
            <p class="stat-label">Open Loans</p>
            <p class="stat-value">{{ $summary['open_loans'] }} · TZS {{ $fmt($summary['open_balance']) }}</p>
            <p class="stat-sub {{ $summary['arrears'] > 0 ? 'text-red-600 font-semibold' : '' }}">Arrears TZS {{ $fmt($summary['arrears']) }}</p>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-3 gap-6 mb-6">
    <div class="card">
        <div class="card-header"><h3 class="text-base font-semibold text-gray-900">Cycle Totals</h3></div>
        <table class="kade-table">
            <tbody>
                <tr><td class="py-2">Cash In</td><td class="text-right font-semibold">TZS {{ $fmt($summary['cash_in']) }}</td></tr>
                <tr><td class="py-2">Cash Out</td><td class="text-right font-semibold">TZS {{ $fmt($summary['cash_out']) }}</td></tr>
                <tr><td class="py-2">Social Fund Contributions</td><td class="text-right">TZS {{ $fmt($summary['social']) }}</td></tr>
                <tr><td class="py-2">Fines Collected</td><td class="text-right">TZS {{ $fmt($summary['fines']) }}</td></tr>
                <tr><td class="py-2 font-semibold">Loan Fund Balance</td><td class="text-right font-bold" style="color:#800020;">TZS {{ $fmt($summary['loan_fund']) }}</td></tr>
                <tr><td class="py-2 font-semibold">Social Fund Balance</td><td class="text-right font-bold" style="color:#800020;">TZS {{ $fmt($summary['social_fund']) }}</td></tr>
            </tbody>
        </table>
    </div>

    <div class="card md:col-span-2">
        <div class="card-header"><h3 class="text-base font-semibold text-gray-900">Member Positions</h3></div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th>Name</th>
                        <th class="text-right">Shares (TZS)</th>
                        <th class="text-right">Social (TZS)</th>
                        <th class="text-right">Principal</th>
                        <th class="text-right">Repaid</th>
                        <th class="text-right">Balance</th>
                        <th class="text-right">Arrears</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($memberRows as $r)
                    <tr>
                        <td class="font-semibold" style="color:#800020;">{{ $r['member_no'] }}</td>
                        <td class="font-medium">{{ $r['name'] }}</td>
                        <td class="text-right">{{ $fmt($r['shares']) }}</td>
                        <td class="text-right">{{ $fmt($r['social']) }}</td>
                        <td class="text-right">{{ $fmt($r['principal']) }}</td>
                        <td class="text-right text-green-700">{{ $fmt($r['repaid']) }}</td>
                        <td class="text-right {{ $r['open_balance'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-500' }}">{{ $fmt($r['open_balance']) }}</td>
                        <td class="text-right {{ $r['arrears'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">{{ $fmt($r['arrears']) }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="8" class="text-center py-8 text-gray-400">No members registered.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="text-base font-semibold text-gray-900">Open Loans Detail</h3>
        <span class="text-xs text-gray-400">Term {{ $cf['cycle_weeks'] }} weeks · Interest {{ $cf['interest_rate'] }}%</span>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Loan No</th>
                    <th>Member</th>
                    <th>Disbursed</th>
                    <th class="text-right">Balance</th>
                    <th class="text-right">Installment</th>
                    <th class="text-right">Paid</th>
                    <th class="text-right">Arrears</th>
                    <th>Due Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($group->openVicobaLoans as $loan)
                <tr>
                    <td class="font-semibold" style="color:#800020;">{{ $loan->loan_no }}</td>
                    <td class="font-medium">{{ $loan->client?->full_name ?? ($loan->member->client->full_name ?? '—') }}</td>
                    <td>{{ $loan->disbursed_at?->format('d/m/Y') }}</td>
                    <td class="text-right text-red-600 font-semibold">{{ $fmt($loan->balance) }}</td>
                    <td class="text-right">{{ $fmt($loan->weekly_installment) }}</td>
                    <td class="text-right text-green-700">{{ $fmt($loan->repayments->sum('amount')) }}</td>
                    <td class="text-right {{ $loan->arrears > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">{{ $fmt($loan->arrears) }}</td>
                    <td>{{ $loan->due_at?->format('d/m/Y') }}</td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center py-8 text-gray-400">No open internal loans.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="mt-8 flex justify-between text-xs text-gray-500 print-header">
    <div>Prepared by: ______________________________</div>
    <div>{{ $institution->name }} — VICOBA fund management</div>
    <div>Approved by: ______________________________</div>
</div>
@endsection