@extends('layouts.app')

@section('title', 'Loan Calculator - FedhaDesk')

@section('content')

@include('partials.module-tabs', ['module' => 'loans'])

<x-page-head icon="ph-calculator" icon-tone="gold" title="Loan Calculator" subtitle="Estimate the repayment schedule for a loan">
    <x-slot:actions>
        <a href="{{ route('loans.index') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i> Back to Loans
        </a>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <x-section icon="ph-sliders-horizontal" title="Loan Parameters" subtitle="Adjust the inputs to recalculate">
        <form data-manual method="GET" class="space-y-4">
            <div>
                <label class="form-label">Loan Product</label>
                <x-form.select name="product_id" id="product_id" required>
                    <option value="">Select product...</option>
                    @foreach($products as $product)
                        <option value="{{ $product->id }}" {{ request('product_id') == $product->id ? 'selected' : '' }}
                            data-rate="{{ $product->interest_rate }}" data-method="{{ $product->interest_method }}"
                            data-pfee="{{ $product->processing_fee_pct ?? 0 }}" data-ifee="{{ $product->insurance_pct ?? 0 }}">
                            {{ $product->name }} ({{ (float) $product->interest_rate }}% {{ \App\Models\LoanProduct::RATE_PERIODS[$product->rate_frequency] ?? 'per month' }}, {{ $product->duration_unit ?? 'months' }} - {{ $product->interest_method }})
                        </option>
                    @endforeach
                </x-form.select>
            </div>
            <div>
                <label class="form-label">Loan Amount (TZS)</label>
                <x-form.input type="number" name="applied_amount" min="1000" step="1000" value="{{ request('applied_amount') }}" placeholder="e.g. 1,000,000" />
            </div>
            <div>
                <label class="form-label">Tenor (in the product's unit)</label>
                <x-form.input type="number" name="tenor" min="1" value="{{ request('tenor') }}" placeholder="e.g. 12" />
            </div>
            <button type="submit" class="kade-btn kade-btn-gold w-full justify-center">
                <i class="ph ph-calculator"></i> Calculate
            </button>
            <p class="text-xs text-gray-400 mt-2">
                Uses the same calculation as real loans, with the product's rate, grace period and repayment type. The effective rate includes the fees taken from the payout.
            </p>
        </form>
    </x-section>

    <div class="lg:col-span-2">
        @if($summary && $rows)
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-4 mb-6">
            <x-stat-card icon="ph-percent" tone="brand" label="Total Interest" value="TZS {{ number_format($summary['total_interest']) }}" hint2="Over the whole loan" />
            <x-stat-card icon="ph-coins" tone="gold" label="Total Repayable" value="TZS {{ number_format($summary['total_repayable']) }}" hint2="Principal and interest" />
            <x-stat-card icon="ph-hand-deposit" tone="green" label="Net Disbursement" value="TZS {{ number_format($summary['net_disbursement']) }}" hint2="What the borrower receives" />
            <x-stat-card icon="ph-receipt" tone="blue" label="Processing Fee" value="TZS {{ number_format($summary['processing_fee']) }}" hint2="Taken at payout" />
            <x-stat-card icon="ph-shield-check" tone="blue" label="Insurance Fee" value="TZS {{ number_format($summary['insurance_fee']) }}" hint2="Taken at payout" />
            <x-stat-card icon="ph-chart-line-up" tone="gold" label="Rate per Year" value="{{ number_format($summary['nominal_rate'], 2) }}%" hint2="Effective: {{ $summary['effective_rate'] === null ? '—' : number_format($summary['effective_rate'], 2) . '%' }}" />
        </div>

        <x-data-card title="Repayment Schedule" subtitle="{{ $institution?->name ?? 'Institution' }} · {{ $summary['interest_method'] }} interest method">
            <table class="kade-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th class="text-right">Principal</th>
                        <th class="text-right">Interest</th>
                        @if(array_sum(array_column($rows, 'fees')) > 0)<th class="text-right">Fees</th>@endif
                        <th class="text-right">Total Due</th>
                        <th class="text-right">Outstanding Balance</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                    <tr>
                        <td>{{ $row['no'] }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($row['principal']) }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($row['interest']) }}</td>
                        @if(array_sum(array_column($rows, 'fees')) > 0)<td class="text-right tabular-nums">TZS {{ number_format($row['fees']) }}</td>@endif
                        <td class="text-right tabular-nums font-semibold">TZS {{ number_format($row['total']) }}</td>
                        <td class="text-right tabular-nums">TZS {{ number_format($row['balance']) }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </x-data-card>
        @else
        <div class="card hidden lg:flex items-center justify-center" style="min-height: 300px;">
            <x-empty icon="ph-calculator" title="No schedule yet" subtitle="Select a product, amount and tenor to see the repayment schedule." />
        </div>
        @endif
    </div>
</div>
@endsection