@extends('layouts.app')

@section('title', $group->name . ' - VICOBA Cycle Report')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

@php
    $cf = $group->config;
    $fmt = fn ($v) => number_format((float) $v, 2);
@endphp
<div class="page-header no-print">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-chart-bar"></i>
        </div>
        <div>
            <h1>VICOBA Cycle Report</h1>
            <p class="subtitle">Cycle #{{ $cycle }} — {{ $group->name }} ({{ $group->code }})</p>
        </div>
    </div>
    <div class="flex flex-wrap gap-2 no-print">
        @if($group->cycle_number > 1)<form method="GET"><x-form.select name="cycle" aria-label="Cycle">@for($no = $group->cycle_number; $no >= 1; $no--)<option value="{{ $no }}" @selected($no === $cycle)>Cycle {{ $no }}</option>@endfor</x-form.select></form>@endif
        <a href="{{ route('vicoba.reports', [$group->id, 'view' => 'pdf', 'cycle' => $cycle]) }}" data-look="pdf" data-look-url="{{ route('vicoba.reports', [$group->id, 'view' => 'pdf', 'cycle' => $cycle]) }}" data-look-name="Cycle report of {{ $group->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> PDF</a>
        <a href="{{ route('vicoba.show', $group->id) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
    </div>
</div>

{{-- Print header --}}
<div class="print-header" style="text-align:center; margin-bottom:16px;">
    <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution->name }}</h1>
    <p style="margin:2px 0; font-size:14px;">VICOBA Cycle Report — {{ $group->name }} ({{ $group->code }})</p>
    <p style="margin:0; font-size:12px; color:#4b5563;">Cycle #{{ $cycle }} · {{ $group->config['meeting_day'] }} meetings · Generated {{ now()->format('d M Y') }}</p>
</div>

{{-- Summary --}}
<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-users-three" label="{{ $summary['active_members'] }} / {{ $summary['members'] }} Active Members" value="{{ $summary['meetings'] }} Meetings" hint2="Held so far" />
    <x-stat-card icon="ph-piggy-bank" label="Shares Collected" value="TZS {{ $fmt($summary['shares']) }}" hint2="Money from members" />
    <x-stat-card icon="ph-coins" label="Loans Disbursed / Repaid" value="TZS {{ $fmt($summary['disbursed']) }}" hint2="TZS {{ $fmt($summary['repayments']) }} repaid" />
    <x-stat-card icon="ph-file-text" label="Open Loans" value="{{ $summary['open_loans'] }} · TZS {{ $fmt($summary['open_balance']) }}" hint2="Arrears TZS {{ $fmt($summary['arrears']) }}" />
</div>

<div class="space-y-6 mb-6">
    <div class="card">
        <div class="card-header"><h3 class="text-base font-semibold text-gray-900">Money at the Meetings of the Cycle</h3></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <tbody>
                    <tr><td class="">Cash In</td><td class="text-right font-semibold">TZS {{ $fmt($summary['cash_in']) }}</td><td class="">Cash Out</td><td class="text-right font-semibold">TZS {{ $fmt($summary['cash_out']) }}</td></tr>
                    <tr><td class="">Social Fund Contributions</td><td class="text-right font-semibold">TZS {{ $fmt($summary['social']) }}</td><td class="">Fines Collected</td><td class="text-right font-semibold">TZS {{ $fmt($summary['fines']) }}</td></tr>
                    <tr><td class="font-semibold">Loan Fund Now</td><td class="text-right font-semibold" style="color:#4E5186;">TZS {{ $fmt($summary['loan_fund']) }}</td><td class="font-semibold">Social Fund Now</td><td class="text-right font-semibold" style="color:#4E5186;">TZS {{ $fmt($summary['social_fund']) }}</td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3 class="text-base font-semibold text-gray-900">Members Now</h3></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>No</th>
                        <th data-mark="person">Name</th>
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
                        <td class="font-semibold" style="color:#4E5186;">{{ $r['member_no'] }}</td>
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
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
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
                    <td class="font-semibold" style="color:#4E5186;">{{ $loan->loan_no }}</td>
                    <td><x-person :of="$loan->client ?? $loan->member" /></td>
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