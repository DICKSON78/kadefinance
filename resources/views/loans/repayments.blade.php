@extends('layouts.app')
@section('title', 'Loan Repayments - KADEFinance')
@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="fa-receipt" icon-tone="green" title="Loan Repayments" subtitle="Payment history for all loans">
    <x-slot:actions>
        <a href="{{ route('loans.repayments') }}" class="kade-btn kade-btn-gold">
            <i class="fas fa-file-export"></i> Export
        </a>
    </x-slot:actions>
</x-page-head>

<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="fa-search" type="text" name="search" value="{{ request('search') }}" placeholder="Receipt/loan number..."/>
        </div>
        <div class="w-48">
            <label class="form-label">Start Date</label>
            <x-form.input type="date" name="from" value="{{ request('from') }}"/>
        </div>
        <div class="w-48">
            <label class="form-label">End Date</label>
            <x-form.input type="date" name="to" value="{{ request('to') }}"/>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold"><i class="fas fa-search"></i> Search</button>
    </form>
</div>

<x-stat-card icon="fa-money-bill-wave" tone="brand" label="Total Payments in Period" value="TZS {{ number_format($total) }}" hint2="{{ now()->format('d M Y') }}" />

<div class="mt-6">
    <x-data-card title="Repayments" :count="$repayments->total()">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Receipt</th>
                    <th>Loan</th>
                    <th>Client</th>
                    <th class="text-right">Amount</th>
                    <th class="text-right">Principal</th>
                    <th class="text-right">Interest</th>
                    <th>Method</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
                @forelse($repayments as $r)
                <tr>
                    <td class="font-semibold" style="color:#800020;">{{ $r->payment_no }}</td>
                    <td>
                        <a href="{{ route('loans.show', $r->loan) }}" class="text-sm font-semibold hover:underline" style="color:#800020;">{{ $r->loan?->loan_no }}</a>
                    </td>
                    <td>
                        <div class="cell-client">
                            <x-avatar :name="$r->loan?->client?->full_name ?? ''" tone="gray" />
                            <div><strong>{{ $r->loan?->client?->full_name ?? '—' }}</strong></div>
                        </div>
                    </td>
                    <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($r->amount) }}</td>
                    <td class="text-right tabular-nums">TZS {{ number_format($r->principal) }}</td>
                    <td class="text-right tabular-nums">TZS {{ number_format($r->interest) }}</td>
                    <td><span class="badge badge-blue">{{ str_replace('_', ' ', $r->payment_method) }}</span></td>
                    <td class="text-gray-500 text-sm">{{ $r->payment_date?->format('d/m/Y') }}</td>
                </tr>
                @empty
                <tr><td colspan="8">
                    <x-empty icon="fa-receipt" title="No payments" subtitle="No payments were made in this period." />
                </td></tr>
                @endforelse
            </tbody>
        </table>
        <x-slot:footer>
            <div class="px-6 py-4">{{ $repayments->links() }}</div>
        </x-slot:footer>
    </x-data-card>
</div>
@endsection