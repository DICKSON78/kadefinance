@extends('layouts.app')

@section('title', 'Loan Product Performance - FedhaDesk')

@section('content')
<div class="page-header">
    <div class="page-header-left">
        <div class="page-header-icon">
            <i class="ph ph-package"></i>
        </div>
        <div>
            <h1>Loan Product Performance</h1>
            <p class="subtitle">Disbursement, repayment and PAR by loan product</p>
        </div>
    </div>
    <button onclick="window.print()" class="kade-btn kade-btn-outline no-print"><i class="ph ph-printer"></i> Print</button>
</div>

<x-stat-cards :cards="$cards" />

<div class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead>
                <tr>
                    <th>Product</th>
                    <th class="text-right">Total Loans</th>
                    <th class="text-right">Disbursed</th>
                    <th class="text-right">Repaid (Principal)</th>
                    <th class="text-right">Outstanding Balance</th>
                    <th class="text-right">PAR Loans</th>
                    <th class="text-right">PAR Amount</th>
                    <th class="text-right">PAR %</th>
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $row)
                <tr>
                    <td class="font-semibold text-gray-900">{{ $row['product'] }}</td>
                    <td class="text-right text-gray-600">{{ number_format($row['total_loans']) }}</td>
                    <td class="text-right text-gray-900">TZS {{ number_format($row['disbursed']) }}</td>
                    <td class="text-right text-green-600">TZS {{ number_format($row['repaid']) }}</td>
                    <td class="text-right" style="color:#4E5186;">TZS {{ number_format($row['outstanding']) }}</td>
                    <td class="text-right {{ $row['par_loans'] > 0 ? 'text-red-600 font-semibold' : 'text-gray-400' }}">{{ number_format($row['par_loans']) }}</td>
                    <td class="text-right {{ $row['par_amount'] > 0 ? 'text-red-600' : 'text-gray-400' }}">TZS {{ number_format($row['par_amount']) }}</td>
                    <td class="text-right">
                        <span class="badge badge-{{ $row['par_pct'] > 10 ? 'red' : ($row['par_pct'] > 3 ? 'amber' : 'green') }}">{{ number_format($row['par_pct'], 2) }}%</span>
                    </td>
                </tr>
                @empty
                <tr>
                    <td colspan="8" class="text-center py-12">
                        <i class="ph ph-package text-4xl text-gray-300 block mb-3"></i>
                        <p class="text-gray-400">No disbursed loans across any product yet.</p>
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection