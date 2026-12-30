@extends('layouts.app')

@section('title', 'Reconciliation - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Reconciliation" subtitle="Check that the books agree with the bank, the cash box and mobile money">
    <x-slot:actions><a href="{{ route('accounting.reconciliation.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New reconciliation</a></x-slot:actions>
</x-page-head>

@if($accounts->isNotEmpty())
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        @foreach($accounts as $row)
            <x-stat-card icon="{{ ['1000' => 'ph-money', '1200' => 'ph-money', '1400' => 'ph-device-mobile'][$row['account']->code] ?? 'ph-bank' }}" :label="$row['account']->name" :value="\App\Support\Money::short($row['balance'])"
                         :hint2="$row['last'] ? 'Checked up to '.$row['last']->ended_at->format('d M Y') : 'Not checked yet'" :href="route('accounting.reconciliation.create', ['coa_id' => $row['account']->id])" />
        @endforeach
        @if($accounts->count() % 4 === 3)
            <x-stat-card icon="ph-check-circle" label="Checked" :value="$accounts->whereNotNull('last')->count().' of '.$accounts->count()" hint2="Accounts checked at least once" />
        @endif
    </div>
@endif

<section class="card">
    <div class="card-header"><h2 class="font-semibold">Past reconciliations</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Account</th><th>Dates</th><th class="text-right">Opening</th><th class="text-right">Ticked</th><th class="text-right">Statement</th><th class="text-right">Difference</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($recons as $recon)
                    <tr>
                        <td class="font-medium">{{ $recon->coa?->name }}</td>
                        <td>{{ $recon->started_at->format('d M') }} to {{ $recon->ended_at->format('d M Y') }}</td>
                        <td class="text-right tabular-nums">{{ number_format($recon->opening_balance, 2) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($recon->cleared_amount, 2) }}</td>
                        <td class="text-right tabular-nums">{{ number_format($recon->closing_balance, 2) }}</td>
                        <td class="text-right tabular-nums font-semibold {{ $recon->reconciled ? '' : 'text-red-700' }}">{{ number_format($recon->difference, 2) }}</td>
                        <td><span class="badge badge-{{ $recon->reconciled ? 'green' : 'amber' }}">{{ $recon->reconciled ? 'Agrees' : 'Not finished' }}</span></td>
                        <td>
                            <div class="flex justify-end gap-1.5">
                                <a href="{{ route('accounting.reconciliation.edit', $recon) }}" class="kade-icon-btn kade-icon-btn-brand" title="Open" aria-label="Open"><i class="ph ph-pencil-simple"></i></a>
                                <form method="POST" action="{{ route('accounting.reconciliation.destroy', $recon) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="kade-icon-btn kade-icon-btn-red" title="Delete" aria-label="Delete" data-confirm="Delete this reconciliation? The journals stay as they are."><i class="ph ph-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8"><x-empty icon="ph-handshake" title="Nothing reconciled yet" subtitle="Take the bank statement for last month and start with the bank account." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
