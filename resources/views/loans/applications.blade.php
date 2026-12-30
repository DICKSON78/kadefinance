@extends('layouts.app')
@section('title', 'Loan Applications - FedhaDesk')
@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-tray" icon-tone="gold" title="Loan Applications" subtitle="Applications awaiting approval">
    <x-slot:actions>
        @can('loans.apply')
        <a href="{{ route('loans.create') }}" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Apply for Loan
        </a>
        @endcan
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

<x-data-card :rows="$applications" title="Applications" :count="$applications->total()">
    <table class="kade-table">
        <thead>
            <tr>
                <th>Number</th>
                <th>Client</th>
                <th class="text-right">Amount</th>
                <th class="text-right">Interest</th>
                <th>Tenure</th>
                <th>Application Date</th>
                <th class="text-right">Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse($applications as $loan)
            <tr>
                <td class="font-semibold" style="color:#4E5186;">{{ $loan->loan_no }}</td>
                <td>
                    <div class="cell-client">
                        <x-avatar :name="$loan->client?->full_name ?? ''" />
                        <div>
                            <strong>{{ $loan->client?->full_name ?? '—' }}</strong>
                            <small>{{ $loan->client?->phone }}</small>
                        </div>
                    </div>
                </td>
                <td class="text-right tabular-nums">TZS {{ number_format($loan->applied_amount) }}</td>
                <td class="text-right tabular-nums">{{ number_format($loan->interest_rate ?? 0, 2) }}%</td>
                <td>{{ $loan->tenor }} {{ $loan->tenor_unit }}</td>
                <td class="text-gray-500">{{ $loan->application_date?->format('d M Y') }}</td>
                <td class="text-right">
                    <div class="flex items-center justify-end gap-1.5">
                        <a href="{{ route('loans.show', $loan) }}" class="kade-icon-btn kade-icon-btn-brand" title="View">
                            <i class="ph ph-eye"></i>
                        </a>
                        @if(($loan->status ?? '') === 'Pending' && ! $isSigned && auth()->user()->can('loans.approve', $loan))
                        <form action="{{ route('loans.approve', $loan) }}" method="POST"
                              data-confirm="Approve this loan?">
                            @csrf
                            <button type="submit" class="kade-icon-btn kade-icon-btn-green" title="Approve">
                                <i class="ph ph-check"></i>
                            </button>
                        </form>
                        @endif
                    </div>
                </td>
            </tr>
            @empty
            <tr><td colspan="7">
                <x-empty icon="ph-tray" title="No pending applications" subtitle="New loan applications will show up here." />
            </td></tr>
            @endforelse
        </tbody>
    </table>
    <x-slot:footer>
        <div class="px-6 py-4">{{ $applications->links() }}</div>
    </x-slot:footer>
</x-data-card>
@endsection