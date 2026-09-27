@extends('layouts.app')

@section('title', 'Fund Ledger - ' . $group->name)

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

@php
    $in = $group->fundLedger->where('direction', 'in')->sum('amount');
    $out = $group->fundLedger->where('direction', 'out')->sum('amount');
@endphp
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="fas fa-scale-balanced"></i>
        </div>
        <div>
            <h1>VICOBA Fund Ledger</h1>
            <p class="subtitle">{{ $group->name }} ({{ $group->code }}) — loan fund &amp; social fund movements</p>
        </div>
    </div>
    <div class="flex gap-2 no-print">
        <button onclick="window.print()" class="kade-btn kade-btn-outline"><i class="fas fa-print"></i> Print</button>
        <a href="{{ route('vicoba.fund', [$group->id, 'view' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="fas fa-file-csv"></i> CSV</a>
    </div>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(22,163,74,0.1);"><i class="fas fa-arrow-down" style="color:#16a34a;"></i></div>
        <div>
            <p class="stat-label">Money In</p>
            <p class="stat-value">TZS {{ number_format($in, 2) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(220,38,38,0.1);"><i class="fas fa-arrow-up" style="color:#dc2626;"></i></div>
        <div>
            <p class="stat-label">Money Out</p>
            <p class="stat-value">TZS {{ number_format($out, 2) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(128,0,32,0.1);"><i class="fas fa-piggy-bank" style="color:#800020;"></i></div>
        <div>
            <p class="stat-label">Loan Fund Balance</p>
            <p class="stat-value">TZS {{ number_format($group->loan_fund, 2) }}</p>
        </div>
    </div>
    <div class="stat-card">
        <div class="stat-icon" style="background:rgba(232,180,76,0.15);"><i class="fas fa-shield-heart" style="color:#d99a2b;"></i></div>
        <div>
            <p class="stat-label">Social Fund Balance</p>
            <p class="stat-value">TZS {{ number_format($group->social_fund, 2) }}</p>
        </div>
    </div>
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Social Fund Payout</h3>
            <span class="text-xs text-gray-400">Welfare support from members' social contributions</span>
        </div>
        <form method="POST" action="{{ route('vicoba.social.out', $group->id) }}" class="card-body space-y-3">
            @csrf
            <div>
                <label class="kade-label">Member</label>
                <x-form.select name="member_id" required>
                    <option value="">Select member…</option>
                    @foreach ($group->members as $m)
                        <option value="{{ $m->pivot->id }}">{{ $m->full_name }} (TZS {{ number_format($m->pivot->social_fund, 2) }})</option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Amount (TZS)</label>
                <x-form.input type="number" name="amount" min="0.01" step="0.01" placeholder="e.g. 50000" required />
            </div>
            <div>
                <label class="kade-label">Reason (optional)</label>
                <x-form.input type="text" name="note" placeholder="e.g. Hospital support" />
            </div>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-hand-holding-medical"></i> Pay Out</button>
        </form>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Fund Adjustment</h3>
            <span class="text-xs text-gray-400">Manual correction / top-up of group fund balances</span>
        </div>
        <form method="POST" action="{{ route('vicoba.fund.adjust', $group->id) }}" class="card-body space-y-3">
            @csrf
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Fund</label>
                    <x-form.select name="fund" required>
                        <option value="loan_fund">Loan Fund</option>
                        <option value="social_fund">Social Fund</option>
                    </x-form.select>
                </div>
                <div>
                    <label class="kade-label">Direction</label>
                    <x-form.select name="direction" required>
                        <option value="in">In (+)</option>
                        <option value="out">Out (−)</option>
                    </x-form.select>
                </div>
            </div>
            <div>
                <label class="kade-label">Amount (TZS)</label>
                <x-form.input type="number" name="amount" min="0.01" step="0.01" required />
            </div>
            <div>
                <label class="kade-label">Reason <span class="text-red-500">*</span></label>
                <x-form.input type="text" name="note" placeholder="e.g. Correction after audit" required />
            </div>
            <button type="submit" class="kade-btn kade-btn-outline"><i class="fas fa-pen"></i> Post Adjustment</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#800020; margin:0;">{{ $institution->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">{{ $group->name }} ({{ $group->code }}) — Fund Ledger</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Transactions</h3>
        <span class="text-xs text-gray-400">{{ $group->fundLedger->count() }} entries</span>
    </div>
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Meeting</th>
                    <th>Member</th>
                    <th>Type</th>
                    <th class="text-right">In (TZS)</th>
                    <th class="text-right">Out (TZS)</th>
                    <th>Note</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($group->fundLedger->sortByDesc('id') as $t)
                <tr>
                    <td>{{ $t->created_at->format('d/m/Y') }}</td>
                    <td class="font-semibold">{{ $t->meeting?->meeting_no ?? '—' }}</td>
                    <td class="font-medium">{{ $t->member?->client?->full_name ?? '—' }}</td>
                    <td><span class="text-xs px-2 py-1 rounded-full" style="background:#f3f4f6;color:#374151;">{{ $t->type }}</span></td>
                    <td class="text-right text-green-700">{{ $t->direction === 'in' ? number_format($t->amount, 2) : '—' }}</td>
                    <td class="text-right text-red-600">{{ $t->direction === 'out' ? number_format($t->amount, 2) : '—' }}</td>
                    <td class="text-xs text-gray-500">{{ $t->note }}</td>
                </tr>
                @empty
                <tr><td colspan="7" class="text-center py-8 text-gray-400">No transactions yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection