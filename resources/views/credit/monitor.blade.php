@extends('layouts.app')

@section('title', 'Credit Watchlist - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-bell"></i>
        </div>
        <div>
            <h1>Credit Watchlist</h1>
            <p class="subtitle">Early-warning: active loans sliding toward default</p>
        </div>
    </div>
    <div class="flex gap-3">
        <a href="{{ route('credit.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-gauge"></i> Assessment
        </a>
        <a href="{{ route('credit.monitor', ['export' => 'csv']) }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-file-csv"></i> CSV
        </a>
        <button onclick="window.print()" class="kade-btn kade-btn-outline">
            <i class="ph ph-printer"></i> Print
        </button>
    </div>
</div>

<x-stat-cards :cards="$cards" />

<div class="card">
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
            <div class="w-8 h-8 rounded-lg flex items-center justify-center" style="background: #F4F5FB;">
                <i class="ph ph-warning text-sm" style="color:#4E5186;"></i>
            </div>
            Loans Past Due ({{ count($watchlist) }})
        </h3>
    </div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Loan</th>
                    <th>Client</th>
                    <th>Product</th>
                    <th class="text-right">Principal</th>
                    <th class="text-right">Outstanding</th>
                    <th class="text-right">Overdue</th>
                    <th class="text-center">DPD</th>
                    <th class="text-center">Score</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($watchlist as $w)
                    @php
                        $worst = $w->dpd;
                        $level = $worst > 90 ? 'Critical' : ($worst > 30 ? 'Watch' : 'Monitor');
                        $color = $worst > 90 ? '#b91c1c' : ($worst > 30 ? '#b45309' : '#4E5186');
                        $score = $w->score;
                    @endphp
                    <tr>
                        <td><a href="{{ route('loans.show', $w->loan->id) }}" class="font-semibold" style="color:#4E5186;">{{ $w->loan->loan_no }}</a></td>
                        <td>{{ $w->loan->client->full_name ?? '—' }}<br><span class="text-xs text-gray-400">{{ $w->loan->client->client_no ?? '' }}</span></td>
                        <td>{{ $w->loan->product->name ?? '—' }}</td>
                        <td class="text-right">{{ number_format($w->loan->disbursed_amount ?: $w->loan->applied_amount, 0) }}</td>
                        <td class="text-right">{{ number_format($w->loan->schedules->sum(fn ($schedule) => $schedule->unpaid()), 0) }}</td>
                        <td class="text-right font-semibold" style="color:{{ $color }};">{{ number_format($w->overdue, 0) }}</td>
                        <td class="text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold" style="background:{{ $color }}22; color:{{ $color }};">{{ $w->dpd }}d</span>
                        </td>
                        <td class="text-center">
                            @if($score)
                                <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold" style="background:#4E518614; color:#4E5186;">
                                    {{ $score->score }} · {{ str_replace('_', ' ', $score->rating) }}
                                </span>
                            @else
                                <span class="text-xs text-gray-400">no score</span>
                            @endif
                        </td>
                        <td class="text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-xs font-semibold" style="background:{{ $color }}22; color:{{ $color }};">
                                {{ $level }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-gray-400 py-8">No overdue active loans — portfolio is healthy.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<style media="print">
    .kade-btn { display: none; }
</style>
@endsection