@extends('layouts.app')

@section('title', 'Fixed Deposit ' . $deposit->deposit_no . ' - FedhaDesk')

@section('content')
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red', 'Renewed' => 'blue', 'Cancelled' => 'gray'];
    $earned = $deposit->interestEarnedBy(today());
    $isEarly = today()->lt($deposit->maturity_date);
    $daysTotal = $deposit->tenor_days ?: 1;
    $daysElapsed = max(0, $deposit->status !== 'Active' && $deposit->closed_date
        ? $deposit->start_date?->diffInDays($deposit->closed_date) ?? 0
        : $deposit->start_date?->diffInDays(now()) ?? 0);
    $progress = min(100, round($daysElapsed / $daysTotal * 100));
    $daysRemaining = $deposit->maturity_date ? max(0, now()->startOfDay()->diffInDays($deposit->maturity_date)) : 0;
@endphp

<x-page-head icon="ph-clock" title="Deposit {{ $deposit->deposit_no }}" subtitle="{{ $deposit->client?->full_name ?? '—' }}">
    <x-slot:actions>
        @if($deposit->status !== 'Cancelled')<button type="button" class="kade-btn kade-btn-outline" data-look="pdf" data-look-url="{{ route('savings.fixed_deposits.certificate', $deposit) }}" data-look-name="Certificate {{ $deposit->deposit_no }}"><i class="ph ph-certificate"></i> Certificate</button>
        @endif
        @if($deposit->status === 'Active' && ! $deposit->renewed_from_id && (float) $deposit->interest_paid_out == 0) @can('savings.reverse')<button type="button" onclick="openModal('undoModal')" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-counter-clockwise"></i> Opened by mistake</button>@endcan @endif
        @if(in_array($deposit->status, ['Active', 'Matured']))
            @can('savings.transact')
            <button onclick="openModal('closeDepositModal')" class="kade-btn kade-btn-outline text-red-600">
                <i class="ph ph-x"></i> Close Deposit
            </button>
            @endcan
        @endif
        <x-record-actions kind="fixed-deposit" :record="$deposit" labels />
        <a href="{{ route('savings.fixed_deposits') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<x-hero :of="$deposit->client" :title="$deposit->client?->full_name ?? $deposit->deposit_no" over="Fixed deposit" :status="$deposit->status" :tone="$statusMap[$deposit->status] ?? 'gray'"
    :facts="[['ph-hash', $deposit->deposit_no], ['ph-package', $deposit->product?->name], ['ph-calendar-blank', $deposit->start_date?->format('d M Y').' to '.$deposit->maturity_date?->format('d M Y')]]" />

<!-- Stats -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-coins" tone="brand" label="Principal" value="TZS {{ number_format($deposit->principal_amount) }}" :hint2="'Since '.$deposit->start_date?->format('d M Y')" />
    <x-stat-card icon="ph-percent" tone="green" label="Expected Interest" value="TZS {{ number_format($deposit->expected_interest) }}" :hint2="(float) $deposit->interest_rate.'% a year'" />
    <x-stat-card icon="ph-money-wavy" tone="gold" label="Maturity Amount" value="TZS {{ number_format($deposit->maturity_amount) }}" hint2="Principal and interest" />
    <x-stat-card icon="ph-hourglass-medium" tone="blue" label="Days Remaining" value="{{ $deposit->status === 'Closed' ? '—' : number_format($daysRemaining) }}" :hint2="'Until '.$deposit->maturity_date?->format('d M Y')" />
</div>

<div class="flex flex-col-reverse gap-6">
    <!-- Deposit details -->
    <div>
        <x-section icon="ph-info" title="Deposit Details" subtitle="Deposit and maturity information">
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-x-8">
            <x-show-row icon="ph-hash" tone="brand" label="No." value="{{ $deposit->deposit_no }}" />
            <x-show-row icon="ph-user" tone="amber" label="Client" value="{{ $deposit->client?->full_name ?? '—' }}" />
            <x-show-row icon="ph-phone" tone="green" label="Phone" value="{{ $deposit->client?->phone ?? '—' }}" />
            <x-show-row icon="ph-package" tone="gold" label="Product" value="{{ $deposit->product?->name ?? '—' }}" />
            <x-show-row icon="ph-percent" tone="blue" label="Interest" value="{{ number_format($deposit->interest_rate, 2) }}%" />
            <x-show-row icon="ph-clock" tone="amber" label="Tenor (Days)" value="{{ number_format($deposit->tenor_days) }} days" />
            <x-show-row icon="ph-calendar-check" tone="green" label="Start" value="{{ $deposit->start_date?->format('d M Y') }}" />
            <x-show-row icon="ph-calendar-dot" tone="blue" label="Maturity" value="{{ $deposit->maturity_date?->format('d M Y') }}" />
            <x-show-row icon="ph-flag-checkered" tone="red" label="Closed" value="{{ $deposit->closed_date?->format('d M Y') ?? '—' }}" />
            <x-show-row icon="ph-warning" tone="red" label="Early Close Penalty" value="{{ (float) $deposit->early_close_penalty ? 'TZS ' . number_format($deposit->early_close_penalty) : '—' }}" />
            <x-show-row icon="ph-coins" tone="green" label="Interest Paid" value="{{ (float) $deposit->interest_paid ? 'TZS ' . number_format($deposit->interest_paid) : '—' }}" />
            <x-show-row icon="ph-scales" tone="gold" label="Tax kept back" value="{{ (float) $deposit->tax_withheld ? 'TZS '.number_format($deposit->tax_withheld) : '—' }}" />
            <x-show-row icon="ph-coins" tone="blue" label="Interest is paid" value="{{ \App\Models\FixedDeposit::INTEREST_EVERY[$deposit->interest_every ?? 'end'] }}{{ (float) $deposit->interest_paid_out ? ', TZS '.number_format($deposit->interest_paid_out).' so far' : '' }}" />
            <x-show-row icon="ph-piggy-bank" tone="brand" label="Savings account" value="{{ $deposit->savingsAccount?->account_no ?? '—' }}" />
            <x-show-row icon="ph-money-wavy" tone="green" label="Paid in" value="{{ $deposit->payment_method === 'Opening' ? 'Brought over from before' : str_replace('_', ' ', $deposit->payment_method ?? 'Cash') }}{{ $deposit->payer_reference ? ', '.$deposit->payer_reference : '' }}" />
            @if($behind > 0)<x-show-row icon="ph-shield-check" tone="amber" label="Behind loans" value="TZS {{ number_format($behind) }}" />@endif
            @if($deposit->cancel_reason)<x-show-row icon="ph-prohibit" tone="red" label="Cancelled" value="{{ $deposit->cancel_reason }}" />@endif
            <x-show-row icon="ph-arrow-clockwise" tone="gray" label="On the last day" value="{{ \App\Models\FixedDeposit::AT_MATURITY[$deposit->at_maturity ?? 'wait'] }}" />
            </div>
        </x-section>
    </div>

    <!-- Progress -->
    <div>
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                        <i class="ph ph-chart-line-up text-sm" style="color:#4E5186;"></i>
                        Deposit Progress
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $deposit->status === 'Closed' ? 'Deposit closed' : 'Time elapsed vs. total tenor' }}</p>
                </div>
                <span class="badge badge-brand">{{ $progress }}%</span>
            </div>
            <div class="card-body space-y-5">
                <div class="progress">
                    <div class="progress-fill" style="width: {{ $progress }}%; background: {{ $progress >= 100 ? '#16a34a' : '#4E5186' }};"></div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-sm">
                    <div class="p-4 rounded-xl bg-gray-50">
                        <p class="text-gray-400 mb-1">Days Elapsed</p>
                        <p class="font-bold text-gray-900">{{ number_format($daysElapsed) }} / {{ number_format($daysTotal) }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-gray-50">
                        <p class="text-gray-400 mb-1">Days Remaining</p>
                        <p class="font-bold text-gray-900">{{ $deposit->status === 'Closed' ? '—' : number_format($daysRemaining) }}</p>
                    </div>
                    <div class="p-4 rounded-xl bg-gray-50">
                        <p class="text-gray-400 mb-1">Interest per Day</p>
                        <p class="font-bold text-gray-900">TZS {{ number_format($daysTotal > 0 ? $deposit->expected_interest / $daysTotal : 0) }}</p>
                    </div>
                </div>
                @if($deposit->status === 'Matured')
                    <div class="rounded-xl px-4 py-3 text-sm font-medium" style="background:#fffbeb; border:1px solid #fde68a; color:#92400e;">
                        <i class="ph ph-check-circle mr-1" style="color:#d97706;"></i>
                        This deposit has matured. Close the deposit to release the final payment.
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

@if(in_array($deposit->status, ['Active', 'Matured']) && auth()->user()->can('savings.transact'))
    @php
        $now = $deposit->interestIfClosedOn(today());
        $lines = array_filter(['Amount put in' => (float) $deposit->principal_amount, 'Interest to today' => $earned, 'Less for ending early' => $now - $earned, 'Interest already paid' => -(float) $deposit->interest_paid_out, 'Tax on interest' => -$tax])
            + ['Client gets' => $deposit->principal_amount + $now - (float) $deposit->interest_paid_out - $tax];
    @endphp
    @include('savings._deposit_close', ['action' => route('savings.fixed_deposits.close', $deposit)] + ($isEarly && $deposit->early_cut === null ? ['typed' => $earned] : []))
@endif
@can('savings.reverse')
    <x-modal id="undoModal" icon="ph-arrow-counter-clockwise" title="Cancel the deposit" subtitle="The money goes back where it came from, and the journal is taken back"><form action="{{ route('savings.fixed_deposits.cancel', $deposit) }}" method="POST" class="space-y-4">@csrf
        <x-field label="Reason" name="reason" required><x-form.input id="undo_reason" name="reason" minlength="5" maxlength="255" required placeholder="e.g. Typed for the wrong client" /></x-field>
        <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('undoModal')" class="kade-btn kade-btn-outline">Back</button><button type="submit" class="kade-btn kade-btn-danger">Cancel the deposit</button></div></form></x-modal>
@endcan
@endsection
