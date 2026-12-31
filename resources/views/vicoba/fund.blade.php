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
    <div class="flex flex-wrap gap-2 no-print">
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('correct')"><i class="ph ph-pencil-simple"></i> Correct a fund</button>
        <a href="{{ route('vicoba.fund', [$group->id, 'view' => 'print']) }}" data-look="page" data-look-url="{{ route('vicoba.fund', [$group->id, 'view' => 'print']) }}" data-look-name="Fund ledger of {{ $group->name }}" class="kade-btn kade-btn-outline"><i class="ph ph-printer"></i> Print</a>
        <a href="{{ route('vicoba.fund', [$group->id, 'view' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-csv"></i> CSV</a>
    </div>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-arrow-down" label="Money In" value="TZS {{ number_format($moneyIn, 2) }}" hint2="All money received" />
    <x-stat-card icon="ph-arrow-up" label="Money Out" value="TZS {{ number_format($moneyOut, 2) }}" hint2="All money given" />
    <x-stat-card icon="ph-piggy-bank" label="Loan Fund Balance" value="TZS {{ number_format($group->loan_fund, 2) }}" hint2="For loans to members" />
    <x-stat-card icon="ph-first-aid-kit" label="Social Fund Balance" value="TZS {{ number_format($group->social_fund, 2) }}" hint2="For help to members" />
</div>

<x-modal id="correct" icon="ph-pencil-simple" title="Correct a fund" subtitle="Only for a mistake. Income and costs have their own page.">
    <form method="POST" action="{{ route('vicoba.fund.adjust', $group->id) }}" class="space-y-4">@csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Fund" name="fund" required><x-form.select name="fund" required><option value="loan_fund">Loan fund</option><option value="social_fund">Social fund</option></x-form.select></x-field>
            <x-field label="Change" name="direction" required><x-form.select name="direction" required><option value="in">Add</option><option value="out">Take away</option></x-form.select></x-field>
        </div>
        <x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" name="amount" min="0.01" step="0.01" required /></x-field>
        <x-field label="Reason" name="note" required><x-form.input name="note" placeholder="e.g. Correction after a cash count" required /></x-field>
        @include('vicoba._foot', ['id' => 'correct', 'label' => 'Save correction'])
    </form>
</x-modal>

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
    <x-list-tools :rows="$entries" /><div class="overflow-x-auto [&_td]:whitespace-nowrap">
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
                    <td>{{ $t->happened_on->format('d/m/Y') }}</td>
                    <td class="font-semibold">{{ $t->meeting?->meeting_no ?? '—' }}</td>
                    <td><x-person :of="$t->member?->client" /></td>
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
    <script>if (window === window.top) { window.addEventListener('load', () => window.print()); }</script>
@endif
@endsection
