@extends('layouts.app')

@section('title', 'Collections Report')

@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between">
        <h1 class="text-2xl font-bold text-gray-900">Collections Report</h1>
        <div class="flex items-center gap-3">
            <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="fas fa-print"></i> Print</button>
        <form method="GET" class="flex items-center gap-3">
            <x-form.input type="date" name="from" value="{{ $from->format('Y-m-d') }}"/>
            <x-form.input type="date" name="to" value="{{ $to->format('Y-m-d') }}"/>
            <button type="submit" class="kade-btn-primary">Filter</button>
        </form>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-5 gap-4">
        <div class="stat-card">
            <p class="text-sm text-gray-500">Total Collections</p>
            <p class="text-2xl font-bold text-[#800020]">{{ number_format($total, 0) }}</p>
        </div>
        <div class="stat-card">
            <p class="text-sm text-gray-500">Principal</p>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($principal, 0) }}</p>
        </div>
        <div class="stat-card">
            <p class="text-sm text-gray-500">Interest</p>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($interest, 0) }}</p>
        </div>
        <div class="stat-card">
            <p class="text-sm text-gray-500">Fees</p>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($fees, 0) }}</p>
        </div>
        <div class="stat-card">
            <p class="text-sm text-gray-500">Penalties</p>
            <p class="text-2xl font-bold text-gray-900">{{ number_format($penalties, 0) }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="card">
            <div class="card-header">
                <h2 class="text-lg font-semibold text-gray-900">By Day</h2>
            </div>
            <div class="card-body p-0">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>Day</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Principal</th>
                            <th class="text-right">Interest</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($byDay as $day)
                            <tr>
                                <td class="font-medium">{{ $day['date'] }}</td>
                                <td class="text-right text-[#800020] font-semibold">{{ number_format($day['total'], 0) }}</td>
                                <td class="text-right">{{ number_format($day['principal'], 0) }}</td>
                                <td class="text-right">{{ number_format($day['interest'], 0) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-gray-500 py-8">No data for this day.</td>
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
            <div class="card-body p-0">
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
                                <td class="font-medium">{{ $method['method'] }}</td>
                                <td class="text-right">{{ number_format($method['count']) }}</td>
                                <td class="text-right text-[#800020] font-semibold">{{ number_format($method['total'], 0) }}</td>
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
            <h2 class="text-lg font-semibold text-gray-900">Recent Repayments</h2>
            <span class="text-sm text-gray-500">{{ $repayments->count() }} total</span>
        </div>
        <div class="card-body p-0">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>Loan Number</th>
                        <th>Client</th>
                        <th class="text-right">Total</th>
                        <th class="text-right">Principal</th>
                        <th class="text-right">Interest</th>
                        <th>Method</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($repayments as $repayment)
                        <tr>
                            <td class="font-medium text-[#800020]">
                                {{ $repayment->loan->loan_number ?? '-' }}
                            </td>
                            <td>{{ $repayment->loan->client->full_name ?? '-' }}</td>
                            <td class="text-right font-semibold">{{ number_format($repayment->amount, 0) }}</td>
                            <td class="text-right">{{ number_format($repayment->principal_amount, 0) }}</td>
                            <td class="text-right">{{ number_format($repayment->interest_amount, 0) }}</td>
                            <td>
                                <span class="badge bg-gray-100 text-gray-800">{{ $repayment->payment_method }}</span>
                            </td>
                            <td>{{ $repayment->payment_date->format('d/m/Y') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-gray-500 py-8">No repayments in this period.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection