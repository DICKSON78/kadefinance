@extends('layouts.app')

@section('title', 'Fund Ledger - ' . $group->name)

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => $group])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-scales"></i>
        </div>
        <div>
            <h1>VICOBA Fund Ledger</h1>
            <p class="subtitle">{{ $group->name }} ({{ $group->code }}) — loan fund &amp; social fund movements</p>
        </div>
    </div>
    <div class="flex gap-2 no-print">
        <a href="{{ route('vicoba.fund', [$group->id, 'view' => 'print']) }}" target="_blank" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
        <a href="{{ route('vicoba.fund', [$group->id, 'view' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-csv"></i> CSV</a>
    </div>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-arrow-down" label="Money In" value="TZS {{ number_format($moneyIn, 2) }}" />
    <x-stat-card icon="ph-arrow-up" label="Money Out" value="TZS {{ number_format($moneyOut, 2) }}" />
    <x-stat-card icon="ph-piggy-bank" label="Loan Fund Balance" value="TZS {{ number_format($group->loan_fund, 2) }}" />
    <x-stat-card icon="ph-first-aid-kit" label="Social Fund Balance" value="TZS {{ number_format($group->social_fund, 2) }}" />
</div>

<div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6 no-print">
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
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-first-aid-kit"></i> Pay Out</button>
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
            <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Post Adjustment</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="print-header no-print">
        <div style="text-align:center; margin:0 0 12px;">
            <h1 style="font-size:20px; color:#4E5186; margin:0;">{{ $institution->name }}</h1>
            <p style="margin:2px 0; font-size:13px;">{{ $group->name }} ({{ $group->code }}) — Fund Ledger</p>
        </div>
    </div>
    <div class="card-header">
        <h3 class="text-lg font-semibold text-gray-900">Transactions</h3>
        <span class="text-xs text-gray-400">{{ number_format($entryCount) }} entries</span>
    </div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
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
                @forelse ($entries as $t)
                <tr>
                    <td>{{ $t->created_at->format('d/m/Y') }}</td>
                    <td class="font-semibold">{{ $t->meeting?->meeting_no ?? '—' }}</td>
                    <td class="font-medium">{{ $t->member?->client?->full_name ?? '—' }}</td>
                    <td><span class="text-xs px-2 py-1 rounded-full" style="background:#f3f4f6;color:#374151;">{{ str_replace('_', ' ', $t->type) }}</span></td>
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
    @if (request('view') !== 'print' && $entries->hasPages())
        <div class="px-5 py-4 no-print">{{ $entries->links() }}</div>
    @endif
</div>

@if (request('view') === 'print')
    <script>window.addEventListener('load', () => window.print());</script>
@endif
@endsection
