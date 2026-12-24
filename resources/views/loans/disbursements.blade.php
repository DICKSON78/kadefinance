@extends('layouts.app')

@section('title', 'Disbursements - KADEFinance')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-hand-deposit" icon-tone="gold" title="Disbursements" subtitle="All loan disbursements">
    <x-slot:actions>
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Add Loan
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

@include('partials.filter-search', ['action' => route('loans.disbursements'), 'placeholder' => 'Number, client name...'])

@php $map = ['Disbursed'=>'brand','Active'=>'green','Paid'=>'green','Bad'=>'red','Written_Off'=>'gray']; @endphp

<x-data-card title="Disbursements" :count="$loans->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>No.</th>
                <th>Client</th>
                <th>Product</th>
                <th class="text-right">Disbursed</th>
                <th class="text-right">Outstanding</th>
                <th>Status</th>
                <th>Disbursed On</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($loans as $loan)
            <tr>
                <td class="font-semibold" style="color:#2F5D5B;">{{ $loan->loan_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$loan->client?->full_name ?? ''" tone="brand" />
                        <div><strong>{{ $loan->client?->full_name ?? '—' }}</strong></div>
                    </div>
                </td>
                <td>{{ $loan->product?->name ?? '—' }}</td>
                <td class="text-right tabular-nums">TZS {{ number_format($loan->disbursed_amount ?? 0) }}</td>
                <td class="text-right tabular-nums" style="color:#2F5D5B;">TZS {{ number_format($loan->outstandingBalance) }}</td>
                <td><span class="badge badge-{{ $map[$loan->status] ?? 'gray' }}">{{ str_replace('_',' ',$loan->status) }}</span></td>
                <td class="text-gray-500 text-sm">{{ $loan->disbursement_date?->format('d M Y') }}</td>
                <td class="text-right">
                    <a href="{{ route('loans.show', $loan) }}" class="kade-icon-btn kade-icon-btn-brand" title="View">
                        <i class="ph ph-eye"></i>
                    </a>
                </td>
            </tr>
            @empty
            <tr><td colspan="8">
                <x-empty icon="ph-hand-coins" title="No disbursements yet" subtitle="Approved loans will be disbursed from their detail page." />
            </td></tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $loans->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection