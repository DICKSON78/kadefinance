@extends('layouts.app')
@section('title', 'Loan Repayments - FedhaDesk')
@section('content')
@can('loans.repay')<div class="flex justify-end mb-2 no-print"><a href="{{ route('loans.payment_files') }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-csv"></i> Payments from a file</a></div>@endcan

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-receipt" icon-tone="green" title="Loan Repayments" subtitle="Payment history for all loans">
    <x-slot:actions>
        <a href="{{ route('loans.repayments') }}" class="kade-btn kade-btn-gold">
            <i class="ph ph-export"></i> Export
        </a>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-money-wavy" label="Received" :value="\App\Support\Money::short($sums->amount)" :hint2="number_format($sums->number).' '.Str::plural('payment', (int) $sums->number)" />
    <x-stat-card icon="ph-coins" label="Principal" :value="\App\Support\Money::short($sums->principal)" hint2="Money that came back" />
    <x-stat-card icon="ph-percent" label="Interest" :value="\App\Support\Money::short($sums->interest)" hint2="Earned" />
    <x-stat-card icon="ph-receipt" label="Fees and penalties" :value="\App\Support\Money::short($sums->fees + $sums->penalty)" :hint2="\App\Support\Money::short($sums->penalty).' is penalties'" />
</div>

<div class="filter-bar">
    <form method="GET" class="flex flex-wrap items-end gap-4">
        <div class="flex-1 min-w-[200px]">
            <label class="form-label">Search</label>
            <x-form.input icon="ph-magnifying-glass" type="text" name="search" value="{{ request('search') }}" placeholder="Receipt/loan number..."/>
        </div>
        <div class="w-48">
            <label class="form-label">Start Date</label>
            <x-form.input type="date" name="from" value="{{ request('from') }}"/>
        </div>
        <div class="w-48">
            <label class="form-label">End Date</label>
            <x-form.input type="date" name="to" value="{{ request('to') }}"/>
        </div>
        <button type="submit" class="kade-btn kade-btn-gold"><i class="ph ph-magnifying-glass"></i> Search</button>
    </form>
</div>

<div class="mt-6">
    <x-data-card :rows="$repayments" title="Repayments" :count="$repayments->total()">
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
                    <td class="font-semibold" style="color:#4E5186;">{{ $r->payment_no }}</td>
                    <td>
                        <a href="{{ route('loans.show', $r->loan) }}" class="text-sm font-semibold hover:underline" style="color:#4E5186;">{{ $r->loan?->loan_no }}</a>
                    </td>
                    <td>
                        <div class="cell-client">
                            <x-avatar :name="$r->loan?->client?->full_name ?? ''" />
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
                    <x-empty icon="ph-receipt" title="No payments" subtitle="No payments were made in this period." />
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