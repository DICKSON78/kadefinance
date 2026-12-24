@extends('layouts.app')

@section('title', ($recon ? 'Edit ' : 'New ') . 'Reconciliation - KADEFinance')

@section('content')
<x-page-head icon="ph-handshake" title="{{ $recon ? 'Edit Reconciliation' : 'New Reconciliation' }}" subtitle="Match cleared bank items to the closing statement balance">
    <x-slot:actions>
        <a href="{{ route('accounting.reconciliation.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i> All Reconciliations
        </a>
    </x-slot:actions>
</x-page-head>

@if($errors->any())
    <div class="filter-bar" style="background:#fef2f2; border-color:#fecaca;">
        <ul class="list-disc ml-6 text-sm" style="color:#b91c1c;">
            @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
        </ul>
    </div>
@endif

<div class="filter-bar">
    <form method="GET" action="{{ route('accounting.reconciliation.create') }}" class="grid grid-cols-1 md:grid-cols-4 gap-4 items-end">
        <div>
            <label class="form-label">Cash / Bank Account</label>
            <x-form.select name="coa_id">
                @foreach($accounts as $account)
                    <option value="{{ $account->id }}" @selected($coaId == $account->id)>{{ $account->code }} — {{ $account->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div>
            <label class="form-label">From date</label>
            <x-form.input type="date" name="started_at" value="{{ $startedAt }}" />
        </div>
        <div>
            <label class="form-label">To date</label>
            <x-form.input type="date" name="ended_at" value="{{ $endedAt }}" />
        </div>
        <div>
            <button type="submit" class="kade-btn kade-btn-gold"><i class="ph ph-funnel"></i> Load items</button>
        </div>
    </form>
</div>

<div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-sign-in" tone="brand" label="Opening Balance" value="{{ number_format($opening, 2) }}" />
    <x-stat-card icon="ph-checks" tone="green" label="Cleared" value="{{ number_format($clearedAmount, 2) }}" />
    <x-stat-card icon="ph-sign-out" tone="brand" label="Closing Balance" value="{{ number_format($closing, 2) }}" />
    <x-stat-card icon="ph-not-equals" :tone="(abs($difference) < 0.01 && $closing > 0) ? 'green' : 'red'" label="Difference" value="{{ number_format($difference, 2) }}" :hint2="(abs($difference) < 0.01 && $closing > 0) ? 'Reconciled' : 'Does not match yet'" />
</div>

@if($closing > 0 && abs($difference) < 0.01)
    <div class="card mb-6" style="border-left:4px solid #16a34a; border-color:#bbf7d0;">
        <div class="card-body flex items-center gap-2" style="color:#15803d;">
            <i class="ph ph-check-circle"></i>
            <span class="text-sm font-medium">Reconciliation is balanced — cleared items match the closing statement balance.</span>
        </div>
    </div>
@endif

<form method="POST" action="{{ $recon ? route('accounting.reconciliation.update', $recon) : route('accounting.reconciliation.store') }}">
    @csrf
    @if($recon) @method('PUT') @endif
    <input type="hidden" name="coa_id" value="{{ $coaId }}">
    <input type="hidden" name="started_at" value="{{ $startedAt }}">
    <input type="hidden" name="ended_at" value="{{ $endedAt }}">
    <input type="hidden" name="closing_balance" value="{{ $closing }}">

    <x-data-card title="Bank statement items" subtitle="{{ \Carbon\Carbon::parse($startedAt)->format('d M Y') }} to {{ \Carbon\Carbon::parse($endedAt)->format('d M Y') }}">
        <table class="data-table">
            <thead>
                <tr>
                    <th>Clear</th>
                    <th>Date</th>
                    <th>Journal No</th>
                    <th>Memo</th>
                    <th class="text-right">Amount (TZS)</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                <tr>
                    <td class="text-center">
                        <input type="checkbox" name="cleared[]" value="{{ $item->id }}" @checked(in_array($item->id, $clearedIds)) class="form-checkbox" style="accent-color:#2F5D5B;">
                    </td>
                    <td class="whitespace-nowrap">{{ $item->journal->entry_date->format('Y-m-d') }}</td>
                    <td class="font-semibold" style="color:#2F5D5B;">{{ $item->journal->journal_no }}</td>
                    <td>{{ $item->memo ?: $item->journal->description }}</td>
                    <td class="text-right tabular-nums font-mono">{{ number_format($item->debit - $item->credit, 2) }}</td>
                </tr>
                @empty
                <tr><td colspan="5">
                    <x-empty icon="ph-list-checks" title="No ledger lines" subtitle="No posted ledger lines for this account in the selected period." />
                </td></tr>
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>
            <div class="sticky-actions">
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input type="checkbox" name="reconciled" value="1" @checked($recon ? $recon->reconciled : (abs($difference) < 0.01)) class="form-checkbox" style="accent-color:#2F5D5B;">
                    Mark as reconciled
                </label>
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> {{ $recon ? 'Update' : 'Save' }} Reconciliation</button>
            </div>
        </x-slot:footer>
    </x-data-card>
</form>

<style media="print">.kade-btn, form input[type=checkbox] { display: none; }</style>
@endsection