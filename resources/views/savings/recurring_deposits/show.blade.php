@extends('layouts.app')

@section('title', 'Deposit ' . $deposit->deposit_no . ' - FedhaDesk')

@section('content')
@php
    $statusMap = ['Active' => 'green', 'Matured' => 'amber', 'Closed' => 'red'];
    $total = $deposit->total_installments ?: 1;
    $paid = min($deposit->paid_installments, $total);
    $pct = round($paid / $total * 100);

    $instStatusMap = ['Paid' => 'green', 'Pending' => 'gray', 'Overdue' => 'red', 'Late' => 'red', 'Partially_Paid' => 'amber'];
@endphp

<x-page-head icon="ph-calendar-blank" title="Deposit {{ $deposit->deposit_no }}" subtitle="{{ $deposit->client?->full_name ?? '—' }}">
    <x-slot:actions>
        @can('savings.transact')
        @if($deposit->status === 'Active' && $deposit->paid_installments < $total)
        <button onclick="openModal('payInstallmentModal')" class="kade-btn kade-btn-primary">
            <i class="ph ph-plus"></i> Receive Installment
        </button>
        @endif
        @if(in_array($deposit->status, ['Active', 'Matured']))
        <button type="button" onclick="openModal('closeDepositModal')" class="kade-btn kade-btn-outline text-red-600"><i class="ph ph-x"></i> Close Deposit</button>
        @endif
        @endcan
        <button type="button" class="kade-btn kade-btn-outline" data-look="pdf" data-look-url="{{ route('savings.recurring_deposits.certificate', $deposit) }}" data-look-name="Contributions {{ $deposit->deposit_no }}"><i class="ph ph-certificate"></i> Contributions</button>
        @if($paid > 0 && in_array($deposit->status, ['Active', 'Matured'])) @can('savings.reverse')<button type="button" onclick="openModal('undoModal')" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-counter-clockwise"></i> Undo last</button>@endcan @endif
        <x-record-actions kind="recurring-deposit" :record="$deposit" labels />
        <a href="{{ route('savings.recurring_deposits') }}" class="kade-btn kade-btn-outline">
            <i class="ph ph-arrow-left"></i>
            <span>Back to List</span>
        </a>
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<x-hero :of="$deposit->client" :title="$deposit->client?->full_name ?? $deposit->deposit_no" over="Recurring deposit" :status="$deposit->status" :tone="$statusMap[$deposit->status] ?? 'gray'"
    :facts="[['ph-hash', $deposit->deposit_no], ['ph-calendar-blank', $deposit->start_date?->format('d M Y').' to '.$deposit->maturity_date?->format('d M Y')], ['ph-coins', 'TZS '.number_format($deposit->installment_amount).', '.str_replace('_', ' ', $deposit->installment_frequency ?? 'monthly')]]" />

<!-- Stats -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-coins" tone="brand" label="Each contribution" value="TZS {{ number_format($deposit->installment_amount) }}" :hint2="ucfirst(str_replace('_', ' ', (string) $deposit->installment_frequency))" />
    <x-stat-card icon="ph-wallet" tone="gold" label="Balance" value="TZS {{ number_format($deposit->balance) }}" hint2="Saved so far" />
    <x-stat-card icon="ph-money-wavy" tone="blue" label="Final Contribution Total" value="TZS {{ number_format($deposit->installment_amount * $total) }}" hint2="When all are paid" />
    <x-stat-card icon="ph-list-checks" tone="green" label="Installments" value="{{ number_format($paid) }} / {{ number_format($total) }}" :hint2="\App\Support\Money::share($paid, $total, 'paid')" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Deposit details -->
    <div class="lg:col-span-1 space-y-6">
        <x-section icon="ph-info" title="Deposit Details" subtitle="Deposit and contribution information">
            <x-show-row icon="ph-hash" tone="brand" label="No." value="{{ $deposit->deposit_no }}" />
            <x-show-row icon="ph-user" tone="amber" label="Client" value="{{ $deposit->client?->full_name ?? '—' }}" />
            <x-show-row icon="ph-phone" tone="green" label="Phone" value="{{ $deposit->client?->phone ?? '—' }}" />
            <x-show-row icon="ph-percent" tone="blue" label="Interest" value="{{ number_format($deposit->interest_rate, 2) }}%" />
            <x-show-row icon="ph-clock" tone="amber" label="Frequency" value="{{ ucfirst(str_replace('_', ' ', $deposit->installment_frequency ?? 'monthly')) }}" />
            <x-show-row icon="ph-list-numbers" tone="gold" label="Number of Installments" value="{{ number_format($total) }}" />
            <x-show-row icon="ph-check-circle" tone="green" label="Paid Installments" value="{{ number_format($paid) }}" />
            <x-show-row icon="ph-package" tone="gold" label="Product" value="{{ $deposit->product?->name ?? '—' }}" />
            <x-show-row icon="ph-piggy-bank" tone="brand" label="Savings account" value="{{ $deposit->savingsAccount?->account_no ?? '—' }}{{ $deposit->auto_pay ? ', pays by itself' : '' }}" />
            <x-show-row icon="ph-arrow-clockwise" tone="gray" label="On the last day" value="{{ \App\Models\FixedDeposit::AT_MATURITY[$deposit->at_maturity ?? 'wait'] }}" />
            @if($deposit->status === 'Closed')<x-show-row icon="ph-coins" tone="green" label="Interest paid" value="TZS {{ number_format($deposit->interest_paid) }}{{ (float) $deposit->tax_withheld ? ', less tax TZS '.number_format($deposit->tax_withheld) : '' }}" />@endif
            <x-show-row icon="ph-calendar-check" tone="green" label="Start" value="{{ $deposit->start_date?->format('d M Y') }}" />
            <x-show-row icon="ph-calendar-dot" tone="blue" label="Maturity" value="{{ $deposit->maturity_date?->format('d M Y') }}" />
        </x-section>
    </div>

    <!-- Installments -->
    <div class="lg:col-span-2">
        <div class="mb-6">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                            <div class="section-icon"><i class="ph ph-chart-line-up"></i></div>
                            Progress
                        </h3>
                        <p class="text-xs text-gray-500 mt-0.5">Installment progress</p>
                    </div>
                    <span class="font-semibold" style="color:#4E5186;">{{ $pct }}%</span>
                </div>
                <div class="px-6 py-4">
                    <div class="progress">
                        <div class="progress-fill" style="width: {{ $pct }}%; background:#6E72A8;"></div>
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
                        <td class="font-semibold" style="color:#4E5186;">{{ $inst->installment_no }}</td>
                        <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($inst->amount) }}</td>
                        <td class="text-gray-500">{{ $inst->due_date?->format('d M Y') }}</td>
                        <td class="text-gray-500">{{ $inst->paid_date?->format('d M Y') ?? '—' }}@if((float) $inst->late_fee > 0)<span class="block text-xs">Late fee TZS {{ number_format($inst->late_fee) }}</span>@endif</td>
                        <td>
                            <span class="badge badge-{{ $instStatusMap[$inst->status] ?? 'gray' }}">{{ str_replace('_', ' ', $inst->status) }}</span>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5">
                            <x-empty icon="ph-calendar-check" title="No installments yet" subtitle="The installment schedule is generated once the deposit is opened." />
                        </td>
                    </tr>
                    @endforelse
                </tbody>
                <tfoot>
                    <tr style="background: #F4F5FB; font-weight: 700;">
                        <td class="p-3" colspan="2">Total</td>
                        <td class="p-3 text-right tabular-nums">TZS {{ number_format($deposit->installments->sum('amount')) }}</td>
                        <td class="p-3" colspan="2">{{ number_format($deposit->installments->where('status', 'Paid')->count()) }} installments paid</td>
                    </tr>
                </tfoot>
            </table>
        </x-data-card>
    </div>
</div>

@if($deposit->status === 'Active' && $deposit->paid_installments < $total && auth()->user()->can('savings.transact'))
<x-modal id="payInstallmentModal" icon="ph-plus" title="Receive Installment" subtitle="TZS {{ number_format($deposit->installment_amount) }} each">
    <form action="{{ route('savings.recurring_deposits.pay', $deposit) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Number of installments</label>
            <x-form.input type="number" name="installments" min="1" max="{{ $total - $deposit->paid_installments }}" value="1" required/>
        </div>
        @include('savings._money', ['id' => 'pay', 'label' => 'Paid in'] + ($deposit->savingsAccount ? ['savings' => 'From savings '.$deposit->savingsAccount->account_no] : []))
        @if($lateFee > 0)<p class="text-sm text-gray-600">A contribution that came after its {{ $deposit->grace_days }} days of grace costs TZS {{ number_format($deposit->missed_fee) }} more. Now that is TZS {{ number_format($lateFee) }} in all.</p>@endif
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('payInstallmentModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">Receive</button>
        </div>
    </form>
</x-modal>
@endif
@if(in_array($deposit->status, ['Active', 'Matured']) && auth()->user()->can('savings.transact'))
    @php
        $full = $deposit->interestEarnedBy(today());
        $lines = array_filter(['Paid in so far' => (float) $deposit->balance, 'Interest to today' => $full, 'Less for ending early' => $interest - $full, 'Tax on interest' => -$tax]) + ['Client gets' => $deposit->balance + $interest - $tax];
    @endphp
    @include('savings._deposit_close', ['action' => route('savings.recurring_deposits.close', $deposit)])
@endif
@can('savings.reverse')
    <x-modal id="undoModal" icon="ph-arrow-counter-clockwise" title="Take back the last contribution" subtitle="The journal is taken back, and the contribution is due again"><form action="{{ route('savings.recurring_deposits.undo', $deposit) }}" method="POST" class="space-y-4">@csrf
        <x-field label="Reason" name="reason" required><x-form.input id="undo_reason" name="reason" minlength="5" maxlength="255" required placeholder="e.g. Typed for the wrong client" /></x-field>
        <div class="flex justify-end gap-3"><button type="button" onclick="closeModal('undoModal')" class="kade-btn kade-btn-outline">Back</button><button type="submit" class="kade-btn kade-btn-danger">Take it back</button></div></form></x-modal>
@endcan
@endsection
