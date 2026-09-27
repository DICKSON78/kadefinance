@extends('layouts.app')

@section('title', 'Deposit ' . $deposit->deposit_no . ' - KADEFinance')

@section('content')
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red'];
    $total = $deposit->total_installments ?: 1;
    $paid = min($deposit->paid_installments, $total);
    $pct = round($paid / $total * 100);

    $instStatusMap = ['Paid' => 'green', 'Pending' => 'gray', 'Overdue' => 'red', 'Partially_Paid' => 'amber'];
@endphp

<x-page-head icon="fa-calendar-alt" title="Deposit {{ $deposit->deposit_no }}" subtitle="{{ $deposit->client?->full_name ?? '—' }}">
    <x-slot:actions>
        <a href="{{ route('savings.recurring_deposits') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i>
            <span>Back to List</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<div class="hero-card mb-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar"><i class="fas fa-calendar-alt"></i></div>
        <div class="flex-1">
            <p class="hero-subtitle mb-1">{{ strtoupper($deposit->status) }} RECURRING DEPOSIT</p>
            <h2 class="hero-title">{{ $deposit->deposit_no }}</h2>
            <div class="hero-meta">
                <span><i class="fas fa-user"></i> {{ $deposit->client?->full_name ?? '—' }}</span>
                <span><i class="fas fa-calendar-alt"></i> {{ $deposit->start_date?->format('d M Y') }} → {{ $deposit->maturity_date?->format('d M Y') }}</span>
                <span><i class="fas fa-coins"></i> TZS {{ number_format($deposit->installment_amount) }}/{{ ucfirst(str_replace('_', ' ', $deposit->installment_frequency ?? 'monthly')) }}</span>
            </div>
        </div>
        <div class="hero-actions flex items-center gap-2">
            <span class="badge badge-{{ $statusMap[$deposit->status] ?? 'gray' }}">{{ $deposit->status }}</span>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="fa-coins" tone="brand" label="Monthly Contribution" value="TZS {{ number_format($deposit->installment_amount) }}" />
    <x-stat-card icon="fa-wallet" tone="gold" label="Balance" value="TZS {{ number_format($deposit->balance) }}" />
    <x-stat-card icon="fa-money-bill-wave" tone="blue" label="Final Contribution Total" value="TZS {{ number_format($deposit->installment_amount * $total) }}" />
    <x-stat-card icon="fa-list-check" tone="green" label="Installments" value="{{ number_format($paid) }} / {{ number_format($total) }}" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Deposit details -->
    <div class="lg:col-span-1 space-y-6">
        <x-section icon="fa-info-circle" title="Deposit Details" subtitle="Deposit and contribution information">
            <x-show-row icon="fa-hashtag" tone="brand" label="No." value="{{ $deposit->deposit_no }}" />
            <x-show-row icon="fa-user" tone="amber" label="Client" value="{{ $deposit->client?->full_name ?? '—' }}" />
            <x-show-row icon="fa-phone" tone="green" label="Phone" value="{{ $deposit->client?->phone ?? '—' }}" />
            <x-show-row icon="fa-percent" tone="blue" label="Interest" value="{{ number_format($deposit->interest_rate, 2) }}%" />
            <x-show-row icon="fa-clock" tone="amber" label="Frequency" value="{{ ucfirst(str_replace('_', ' ', $deposit->installment_frequency ?? 'monthly')) }}" />
            <x-show-row icon="fa-list-ol" tone="gold" label="Number of Installments" value="{{ number_format($total) }}" />
            <x-show-row icon="fa-check-circle" tone="green" label="Paid Installments" value="{{ number_format($paid) }}" />
            <x-show-row icon="fa-calendar-check" tone="green" label="Start" value="{{ $deposit->start_date?->format('d M Y') }}" />
            <x-show-row icon="fa-calendar-day" tone="blue" label="Maturity" value="{{ $deposit->maturity_date?->format('d M Y') }}" />
        </x-section>
    </div>

    <!-- Installments -->
    <div class="lg:col-span-2">
        <div class="mb-6">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <div class="section-icon"><i class="fas fa-chart-line"></i></div>
                            Progress
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">Installment progress</p>
                    </div>
                    <span class="font-semibold" style="color:#800020;">{{ $pct }}%</span>
                </div>
                <div class="px-6 py-4">
                    <div class="progress">
                        <div class="progress-fill" style="width: {{ $pct }}%; background: linear-gradient(90deg, #800020, #e8b44c);"></div>
                    </div>
                </div>
            </div>
        </div>

        <x-data-card title="Installment Schedule" :count="$deposit->installments->count()">
            <x-slot:actions>
                <span class="badge badge-brand">{{ $pct }}% Paid</span>
            </x-slot:actions>

            <table class="kade-table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th class="text-right">Amount</th>
                        <th>Due Date</th>
                        <th>Paid Date</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($deposit->installments as $inst)
                    <tr>
                        <td class="font-semibold" style="color:#800020;">{{ $inst->installment_no }}</td>
                        <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($inst->amount) }}</td>
                        <td class="text-gray-500">{{ $inst->due_date?->format('d M Y') }}</td>
                        <td class="text-gray-500">{{ $inst->paid_date?->format('d M Y') ?? '—' }}</td>
                        <td>
                            <span class="badge badge-{{ $instStatusMap[$inst->status] ?? 'gray' }}">{{ str_replace('_', ' ', $inst->status) }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="fa-calendar-check" title="No installments yet" subtitle="The installment schedule is generated once the deposit is opened." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                        <td class="p-3" colspan="2">Total</td>
                        <td class="p-3 text-right tabular-nums">TZS {{ number_format($deposit->installments->sum('amount')) }}</td>
                        <td class="p-3" colspan="2">{{ number_format($deposit->installments->where('status', 'Paid')->count()) }} installments paid</td>
                    </tr>
                </tfoot>
            </table>
        </x-data-card>
    </div>
</div>
@endsection