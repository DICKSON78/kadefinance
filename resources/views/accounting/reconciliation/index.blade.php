@extends('layouts.app')

@section('title', 'Bank Reconciliations - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head icon="fa-handshake" title="Bank &amp; Cash Reconciliations" subtitle="Reconciliation history by period">
    <x-slot:actions>
        <a href="{{ route('accounting.reconciliation.create') }}" class="kade-btn kade-btn-primary">
            <i class="fas fa-plus"></i> New Reconciliation
        </a>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
    <x-stat-card icon="fa-circle-check" tone="green" label="Reconciled" value="{{ number_format($reconciledTotal, 2) }}" />
    <x-stat-card icon="fa-spinner" tone="amber" label="In Progress" value="{{ number_format($inProgressTotal, 2) }}" />
    <x-stat-card icon="fa-layer-group" tone="brand" label="Total Reconciliations" value="{{ $recons->count() }}" />
</div>

<x-data-card title="Reconciliation History" :count="$recons->count()">
    <table class="data-table">
        <thead>
            <tr>
                <th>Account</th>
                <th>Period</th>
                <th class="text-right">Opening</th>
                <th class="text-right">Cleared</th>
                <th class="text-right">Closing</th>
                <th class="text-right">Difference</th>
                <th>Status</th>
                <th class="text-center">Action</th>
            </tr>
        </thead>
        <tbody>
            @forelse($recons as $recon)
            <tr>
                <td class="font-semibold" style="color:#800020;">{{ $recon->coa?->code }} — {{ $recon->coa?->name }}</td>
                <td class="whitespace-nowrap">{{ $recon->started_at->format('d M Y') }} → {{ $recon->ended_at->format('d M Y') }}</td>
                <td class="text-right tabular-nums font-mono">{{ number_format($recon->opening_balance, 2) }}</td>
                <td class="text-right tabular-nums font-mono">{{ number_format($recon->cleared_amount, 2) }}</td>
                <td class="text-right tabular-nums font-mono">{{ number_format($recon->closing_balance, 2) }}</td>
                <td class="text-right tabular-nums font-mono {{ abs($recon->difference) < 0.01 ? 'text-green-700' : 'text-red-600' }}">{{ number_format($recon->difference, 2) }}</td>
                <td>
                    @if($recon->reconciled)
                        <span class="badge badge-green"><i class="fas fa-circle-check"></i> Reconciled</span>
                    @else
                        <span class="badge badge-amber"><i class="fas fa-spinner"></i> In Progress</span>
                    @endif
                </td>
                <td class="text-center">
                    <div class="flex items-center justify-center gap-1.5">
                        <a href="{{ route('accounting.reconciliation.edit', $recon) }}" class="kade-icon-btn kade-icon-btn-brand" title="Edit">
                            <i class="fas fa-pen-to-square"></i>
                        </a>
                        <form method="POST" action="{{ route('accounting.reconciliation.destroy', $recon) }}"
                              data-confirm="Delete this reconciliation record?">
                            @csrf @method('DELETE')
                            <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete">
                                <i class="fas fa-trash"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="8">
                <x-empty icon="fa-handshake" title="No reconciliations yet" subtitle="Start one for a cash or bank account." />
            </td></tr>
            @endforelse
        </tbody>
    </table>
</x-data-card>
@endsection