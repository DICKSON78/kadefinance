@extends('layouts.app')

@section('title', 'Collections Report')

@section('content')
<x-page-head title="Collections Report" subtitle="Payments received from {{ $from->format('d M Y') }} to {{ $to->format('d M Y') }}">
    <x-slot:actions>
        <form method="GET" class="flex flex-wrap items-center gap-2 no-print">
            <x-form.input type="date" name="from" value="{{ $from->format('Y-m-d') }}" aria-label="From" class="!w-auto" />
            <x-form.input type="date" name="to" value="{{ $to->format('Y-m-d') }}" aria-label="To" class="!w-auto" />
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Filter</button>
        </form>
        <button type="button" onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
    </x-slot:actions>
</x-page-head>

<div class="space-y-6">
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card icon="ph-money-wavy" label="Collected" value="{{ number_format($total, 0) }}" hint2="All payments" />
        <x-stat-card icon="ph-coins" label="Principal" value="{{ number_format($principal, 0) }}" :hint2="\App\Support\Money::share($principal, $total, 'of all payments')" />
        <x-stat-card icon="ph-percent" label="Interest" value="{{ number_format($interest, 0) }}" :hint2="\App\Support\Money::share($interest, $total, 'of all payments')" />
        <x-stat-card icon="ph-receipt" label="Fees and penalties" value="{{ number_format($fees + $penalties, 0) }}" :hint2="'Fees '.number_format($fees).', penalties '.number_format($penalties)" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="card">
            <div class="card-header">
                <h2 class="text-lg font-semibold text-gray-900">By Day</h2>
            </div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Day</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Principal</th>
                            <th class="text-right">Interest</th>
                            <th class="text-right">Fees and Penalties</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($byDay as $day)
                            <tr>
                                <td class="font-medium">{{ \Illuminate\Support\Carbon::parse($day['date'])->format('d M Y') }}</td>
                                <td class="text-right font-semibold">{{ number_format($day['total'], 0) }}</td>
                                <td class="text-right">{{ number_format($day['principal'], 0) }}</td>
                                <td class="text-right">{{ number_format($day['interest'], 0) }}</td>
                                <td class="text-right">{{ number_format($day['other'], 0) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-gray-500 py-8">No payments in this period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="text-lg font-semibold text-gray-900">By Payment Method</h2>
            </div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Payment Method</th>
                            <th class="text-right">Count</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($byMethod as $method)
                            <tr>
                                <td class="font-medium">{{ str_replace('_', ' ', $method['method']) }}</td>
                                <td class="text-right">{{ number_format($method['count']) }}</td>
                                <td class="text-right font-semibold">{{ number_format($method['total'], 0) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="text-center text-gray-500 py-8">No payment data.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header flex items-center justify-between">
            <h2 class="text-lg font-semibold text-gray-900">Payments</h2>
            <span class="text-sm text-gray-500">{{ $repayments->count() }} received</span>
        </div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Loan Number</th>
                        <th>Client</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Principal</th>
                        <th class="text-right">Interest</th>
                        <th class="text-right">Fees and Penalties</th>
                        <th>Method</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($repayments as $repayment)
                        <tr>
                            <td class="font-medium text-[#4E5186]">
                                @if($repayment->loan)<a href="{{ route('loans.show', $repayment->loan) }}" class="hover:underline">{{ $repayment->loan->loan_no }}</a>@else—@endif
                            </td>
                            <td>{{ $repayment->loan->client->full_name ?? '—' }}</td>
                            <td class="text-right font-semibold">{{ number_format($repayment->amount, 0) }}</td>
                            <td class="text-right">{{ number_format($repayment->principal, 0) }}</td>
                            <td class="text-right">{{ number_format($repayment->interest, 0) }}</td>
                            <td class="text-right">{{ number_format($repayment->fees + $repayment->penalty, 0) }}</td>
                            <td>
                                <span class="badge bg-gray-100 text-gray-800">{{ str_replace('_', ' ', $repayment->payment_method) }}</span>
                            </td>
                            <td>{{ $repayment->payment_date->format('d M Y') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center text-gray-500 py-8">No repayments in this period.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
