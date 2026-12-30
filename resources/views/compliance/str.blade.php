@extends('layouts.app')

@section('title', 'STR Log - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'compliance'])

<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-warning"></i>
        </div>
        <div>
            <h1>Suspicious Transaction Log</h1>
            <p class="subtitle">STR register for FIU submission — Anti-Money Laundering Act 2021 (Section 12)</p>
        </div>
    </div>
</div>

<x-stat-cards :cards="$cards" />

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <div class="card">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Log a Suspicious Transaction</h3>
            <span class="text-xs text-gray-400">Filed within 24 hours of detection</span>
        </div>
        <form method="POST" action="{{ route('compliance.str_store') }}" class="card-body space-y-4">
            @csrf
            <div>
                <label class="kade-label">Client (if known)</label>
                <x-form.select name="client_id">
                    <option value="">— Anonymous / Unknown —</option>
                    @foreach ($clients as $c)
                        <option value="{{ $c->id }}">{{ $c->full_name }} ({{ $c->client_no }})</option>
                    @endforeach
                </x-form.select>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="kade-label">Transaction Date</label>
                    <x-form.input type="date" name="transaction_date" required />
                </div>
                <div>
                    <label class="kade-label">Amount (TZS)</label>
                    <x-form.input type="number" step="0.01" min="0" name="amount" required placeholder="0.00" />
                </div>
            </div>
            <div>
                <label class="kade-label">Channel</label>
                <x-form.select name="channel">
                    <option value="Cash">Cash</option>
                    <option value="Bank">Bank / Transfer</option>
                    <option value="Mobile_Money">Mobile Money</option>
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Reason for Suspicion</label>
                <x-form.select name="reason" required>
                    <option value="">— Select —</option>
                    <option value="Multiple cash deposits below CTR threshold">Structuring / multiple cash deposits below CTR</option>
                    <option value="Unexplained large cash payment">Unexplained large cash payment</option>
                    <option value="Early repayment with unclear source">Early repayment with unclear source of funds</option>
                    <option value="Account activity inconsistent with profile">Activity inconsistent with client profile</option>
                    <option value="Foreign currency / cross-border">Foreign currency / cross-border concern</option>
                    <option value="Rapid funds pass-through">Rapid funds pass-through</option>
                </x-form.select>
            </div>
            <div>
                <label class="kade-label">Account No.</label>
                <x-form.input type="text" name="account_no" placeholder="Optional" />
            </div>
            <div>
                <label class="kade-label">Details</label>
                <x-form.textarea name="description" rows="3" placeholder="Brief description of the suspicious transaction..."></x-form.textarea>
            </div>
            <button type="submit" class="kade-btn kade-btn-primary w-full"><i class="ph ph-flag"></i> Record STR</button>
        </form>
    </div>

    <div class="card lg:col-span-2">
        <div class="card-header">
            <h3 class="text-lg font-semibold text-gray-900">Logged STRs</h3>
            <a href="{{ route('compliance.str', ['view' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
        </div>
        <div class="overflow-x-auto">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Ref</th>
                        <th>Date</th>
                        <th>Client</th>
                        <th>Channel</th>
                        <th class="text-right">Amount</th>
                        <th>Reason</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($strs as $s)
                    <tr>
                        <td class="font-semibold" style="color:#4E5186;">{{ $s->reference_no }}</td>
                        <td>{{ $s->transaction_date->format('d/m/Y') }}</td>
                        <td class="font-medium">{{ $s->client?->full_name ?? $s->complainant_name ?? '—' }}</td>
                        <td>{{ $s->channel ?? '—' }}</td>
                        <td class="text-right font-semibold">TZS {{ number_format($s->amount, 2) }}</td>
                        <td class="text-xs text-gray-600 max-w-xs">{{ $s->reason }}</td>
                        <td>
                            <form method="POST" action="{{ route('compliance.str_status', $s->id) }}" class="flex items-center gap-1">
                                @csrf
                                <x-form.select name="status" class="!py-1 !px-2 text-xs" onchange="this.form.submit()">
                                    @foreach (['Logged', 'Under_Review', 'Filed'] as $st)
                                        <option value="{{ $st }}" {{ $s->status === $st ? 'selected' : '' }}>{{ $st }}</option>
                                    @endforeach
                                </x-form.select>
                            </form>
                        </td>
                        <td class="text-right"><x-record-actions kind="str" :record="$s" /></td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="text-center py-8 text-gray-400">No suspicious transactions logged yet.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection