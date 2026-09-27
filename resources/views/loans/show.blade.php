@extends('layouts.app')

@section('title', 'Loan - ' . $loan->loan_no)

@section('content')
<x-page-head icon="fa-money-bill-wave" title="Loan {{ $loan->loan_no }}" subtitle="{{ $loan->client?->full_name }} — {{ $loan->product?->name }}">
    <x-slot:actions>
        <a href="{{ route('loans.index') }}" class="kade-btn kade-btn-outline">
            <i class="fas fa-arrow-left"></i> Back
        </a>
        @if($loan->status === 'Pending')
            <form action="{{ route('loans.approve', $loan) }}" method="POST"
                  data-confirm="Approve this loan?">
                @csrf
                <button type="submit" class="kade-btn kade-btn-primary">
                    <i class="fas fa-check"></i> Approve
                </button>
            </form>
            <form action="{{ route('loans.reject', $loan) }}" method="POST">
                @csrf
                <button type="submit" class="kade-btn kade-btn-danger">
                    <i class="fas fa-times"></i> Reject
                </button>
            </form>
        @endif
        @if($loan->status === 'Approved')
            <button onclick="openModal('disburseModal')" class="kade-btn kade-btn-primary">
                <i class="fas fa-money-bill"></i> Disburse Loan
            </button>
        @endif
        @if(in_array($loan->status, ['Disbursed','Active']))
            <a href="{{ route('loans.agreement', $loan) }}" class="kade-btn kade-btn-outline" target="_blank">
                <i class="fas fa-file-pdf"></i> Loan Agreement
            </a>
            <a href="{{ route('loans.restructures', $loan) }}" class="kade-btn kade-btn-outline">
                <i class="fas fa-sync-alt"></i> Restructure
            </a>
            <button onclick="openModal('writeOffModal')" class="kade-btn kade-btn-danger">
                <i class="fas fa-eraser"></i> Write Off
            </button>
            <button onclick="openModal('repayModal')" class="kade-btn kade-btn-gold">
                <i class="fas fa-hand-holding-usd"></i> Receive Payment
            </button>
        @endif
    </x-slot:actions>
</x-page-head>

<!-- Status hero -->
<div class="hero-card mb-6">
    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
        <div class="hero-avatar"><i class="fas fa-file-invoice-dollar"></i></div>
        <div class="flex-1">
            <p class="hero-subtitle mb-1">{{ strtoupper($loan->status) }} LOAN</p>
            <h2 class="hero-title">{{ $loan->loan_no }}</h2>
            <div class="hero-meta">
                <span><i class="fas fa-user"></i> {{ $loan->client?->full_name ?? '—' }}</span>
                <span><i class="fas fa-box-open"></i> {{ $loan->product?->name ?? '—' }}</span>
                <span><i class="fas fa-calendar-alt"></i> {{ $loan->application_date?->format('d M Y') }}</span>
            </div>
        </div>
        <div class="hero-actions flex items-center gap-2">
            @php $heroMap = ['Pending'=>'amber','Approved'=>'blue','Disbursed'=>'gold','Active'=>'green','Paid'=>'green','Rejected'=>'red','Written_Off'=>'gray']; @endphp
            <span class="badge badge-{{ $heroMap[$loan->status] ?? 'gray' }}">{{ str_replace('_',' ',$loan->status) }}</span>
        </div>
    </div>
</div>

<!-- Stats -->
<div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="fa-file-invoice-dollar" tone="brand" label="Applied" value="TZS {{ number_format($loan->applied_amount) }}" />
    <x-stat-card icon="fa-money-bill-wave" tone="blue" label="Disbursed" value="TZS {{ number_format($loan->disbursed_amount ?? 0) }}" />
    <x-stat-card icon="fa-check-circle" tone="green" label="Paid" value="TZS {{ number_format($loan->totalPaid) }}" />
    <x-stat-card icon="fa-exclamation-triangle" tone="red" label="Outstanding" value="TZS {{ number_format($loan->outstandingBalance) }}" />
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left column: details -->
    <div class="space-y-6">
        <x-section icon="fa-info-circle" title="Loan Details" subtitle="Application and disbursement information">
            <x-show-row icon="fa-box-open" tone="blue" label="Product" value="{{ $loan->product?->name ?? '—' }}" />
            <x-show-row icon="fa-percent" tone="gold" label="Interest rate" value="{{ number_format($loan->interest_rate ?? 0, 2) }}%" />
            <x-show-row icon="fa-clock" tone="amber" label="Tenure" value="{{ $loan->tenor }} {{ $loan->tenor_unit }}" />
            <x-show-row icon="fa-bullseye" tone="brand" label="Purpose" value="{{ $loan->purpose ?? '—' }}" />
            <x-show-row icon="fa-calendar-check" tone="green" label="Application date" value="{{ $loan->application_date?->format('d M Y') }}" />
            <x-show-row icon="fa-calendar-day" tone="blue" label="Disbursement date" value="{{ $loan->disbursement_date?->format('d M Y') ?? '—' }}" />
            <x-show-row icon="fa-flag-checkered" tone="purple" label="Maturity date" value="{{ $loan->maturity_date?->format('d M Y') ?? '—' }}" />
            <x-show-row icon="fa-receipt" tone="red" label="Processing fee" value="TZS {{ number_format($loan->processing_fee) }}" />
            <x-show-row icon="fa-shield-halved" tone="green" label="Insurance fee" value="TZS {{ number_format($loan->insurance_fee) }}" />
            <x-show-row icon="fa-user-tie" tone="gray" label="Loan officer" value="{{ $loan->loanOfficer?->name ?? $loan->loanOfficer?->email ?? '—' }}" />
        </x-section>

        <x-section icon="fa-handshake" title="Guarantors" subtitle="Guarantor record for this loan">
            <x-show-row icon="fa-user" tone="brand" label="Guarantor 1" value="{{ $loan->guarantor1?->full_name ?? '—' }}" />
            <x-show-row icon="fa-user" tone="gold" label="Guarantor 2" value="{{ $loan->guarantor2?->full_name ?? '—' }}" />
            @if($loan->notes)
                <div class="pt-3 mt-2 border-t border-gray-100">
                    <p class="text-xs text-gray-400 mb-1">Notes</p>
                    <p class="text-sm text-gray-700">{{ $loan->notes }}</p>
                </div>
            @endif
        </x-section>

        @if($loan->repayments->count())
        <x-section icon="fa-credit-card" title="Repayment History" subtitle="Recent payments made against this loan">
            @foreach($loan->repayments->take(8) as $repay)
                <div class="flex justify-between items-center py-2.5">
                    <div>
                        <p class="text-sm font-semibold text-gray-900">TZS {{ number_format($repay->amount) }}</p>
                        <p class="text-xs text-gray-400">{{ $repay->payment_date?->format('d M Y') }} · {{ str_replace('_',' ',$repay->payment_method) }}</p>
                    </div>
                    <span class="badge badge-green"><i class="fas fa-check"></i> Paid</span>
                </div>
            @endforeach
        </x-section>
        @endif
    </div>

    <!-- Right column: repayment schedule -->
    <div class="lg:col-span-2">
        @php
            $paidCount = $loan->schedules->where('status', 'Paid')->count();
            $totalInst = $loan->schedules->count();
            $pct = $totalInst > 0 ? round(($paidCount / $totalInst) * 100) : 0;
        @endphp
        <div class="card">
            <div class="card-header">
                <div>
                    <h3 class="text-lg font-bold text-gray-900 flex items-center gap-2">
                        <div class="section-icon"><i class="fas fa-calendar-alt"></i></div>
                        Repayment Schedule
                    </h3>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $paidCount }} of {{ $totalInst }} installments paid</p>
                </div>
                <span class="badge badge-brand">{{ $pct }}% Paid</span>
            </div>
            @if($totalInst > 0)
                <div class="px-6 pt-4">
                    <div class="progress">
                        <div class="progress-fill brand" style="width: {{ $pct }}%;"></div>
                    </div>
                </div>
            @endif
            <div class="overflow-x-auto">
                <table class="kade-table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Date</th>
                            <th class="text-right">Principal</th>
                            <th class="text-right">Interest</th>
                            <th class="text-right">Fees</th>
                            <th class="text-right">Penalty</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Paid</th>
                            <th class="text-right">Balance</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($loan->schedules as $sch)
                        <tr>
                            <td class="font-semibold" style="color:#800020;">{{ $sch->installment_no }}</td>
                            <td class="text-gray-500">{{ $sch->due_date?->format('d/m/Y') }}</td>
                            <td class="text-right tabular-nums">TZS {{ number_format($sch->principal) }}</td>
                            <td class="text-right tabular-nums">TZS {{ number_format($sch->interest) }}</td>
                            <td class="text-right tabular-nums">TZS {{ number_format($sch->fees) }}</td>
                            <td class="text-right tabular-nums">TZS {{ number_format($sch->penalty) }}</td>
                            <td class="text-right tabular-nums font-semibold text-gray-900">TZS {{ number_format($sch->total) }}</td>
                            <td class="text-right tabular-nums text-emerald-600">TZS {{ number_format($sch->paid_total) }}</td>
                            <td class="text-right tabular-nums font-semibold" style="color:{{ $sch->balance > 0 ? '#800020' : '#16a34a' }};">TZS {{ number_format($sch->balance) }}</td>
                            <td>
                                @php $schMap = ['Pending'=>'amber','Partially_Paid'=>'blue','Paid'=>'green']; @endphp
                                <span class="badge badge-{{ $schMap[$sch->status] ?? 'gray' }}">{{ str_replace('_', ' ', $sch->status) }}</span>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="10">
                            <x-empty icon="fa-calendar-xmark" title="No schedule yet" subtitle="The repayment schedule is generated once the loan is approved." />
                        </td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr style="background: rgba(128,0,32,0.03); font-weight: 700;">
                            <td colspan="2" class="p-3">Total</td>
                            <td class="p-3 text-right tabular-nums">TZS {{ number_format($loan->schedules->sum('principal')) }}</td>
                            <td class="p-3 text-right tabular-nums">TZS {{ number_format($loan->schedules->sum('interest')) }}</td>
                            <td class="p-3 text-right tabular-nums">TZS {{ number_format($loan->schedules->sum('fees')) }}</td>
                            <td class="p-3 text-right tabular-nums">TZS {{ number_format($loan->schedules->sum('penalty')) }}</td>
                            <td class="p-3 text-right tabular-nums">TZS {{ number_format($loan->schedules->sum('total')) }}</td>
                            <td class="p-3 text-right tabular-nums text-emerald-600">TZS {{ number_format($loan->schedules->sum('paid_total')) }}</td>
                            <td class="p-3 text-right tabular-nums" style="color:#800020;">TZS {{ number_format($loan->schedules->sum('balance')) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Disburse modal -->
<x-modal id="disburseModal" icon="fa-money-bill-wave" title="Disburse Loan" subtitle="Confirm the disbursement details">
    <form action="{{ route('loans.disburse', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <p class="text-sm text-gray-500">
            Disbursement date: <strong>{{ now()->format('d/m/Y') }}</strong>. Net amount:
            <strong style="color:#800020;">TZS {{ number_format($loan->approved_amount - $loan->processing_fee - $loan->insurance_fee) }}</strong>
        </p>
        <div>
            <label class="form-label">Disbursement Date</label>
            <x-form.input type="date" name="disbursement_date" value="{{ now()->toDateString() }}" required/>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('disburseModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-check"></i> Confirm Disbursement</button>
        </div>
    </form>
</x-modal>

<!-- Repay modal -->
<x-modal id="repayModal" icon="fa-hand-holding-usd" title="Receive Payment" subtitle="Outstanding balance: TZS {{ number_format($loan->outstandingBalance) }}">
    <form action="{{ route('loans.repay', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Amount (TZS)</label>
            <x-form.input type="number" name="amount" min="1" required placeholder="0"/>
        </div>
        <div>
            <label class="form-label">Payment Date</label>
            <x-form.input type="date" name="payment_date" value="{{ now()->toDateString() }}" required/>
        </div>
        <div>
            <label class="form-label">Payment Method</label>
            <x-form.select name="payment_method" required>
                <option value="Cash">Cash</option>
                <option value="Bank">Bank (Transfer/Deposit)</option>
                <option value="Mobile_Money">Mobile (M-Pesa/Tigo Pesa/Airtel)</option>
                <option value="Clickpesa">Mobile Money Push (Clickpesa)</option>
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Notes</label>
            <x-form.input type="text" name="notes" placeholder="Reference..."/>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('repayModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="fas fa-save"></i> Save Payment</button>
        </div>
    </form>
</x-modal>

@if(in_array($loan->status, ['Disbursed','Active']))
<x-modal id="writeOffModal" icon="fa-eraser" title="Write Off Loan" subtitle="This will charge the outstanding balance to the loan loss provision and close the loan.">
    <form action="{{ route('loans.writeoff', $loan) }}" method="POST">
        @csrf
        <div class="mb-4 p-3 rounded-lg" style="background:#fff7f8; border:1px solid #f3c4c9;">
            <p class="text-sm font-semibold mb-1" style="color:#800020;">Outstanding to write off</p>
            <p class="text-xl font-bold" style="color:#800020;">TZS {{ number_format($loan->outstandingBalance) }}</p>
        </div>
        <div>
            <label class="kade-label" for="writeoff_reason">Reason for write-off <span class="text-red-600">*</span></label>
            <x-form.textarea name="reason" id="writeoff_reason" rows="3" placeholder="e.g. Client deceased, fraud, prolonged Loss classification" required></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3 mt-4">
            <button type="button" onclick="closeModal('writeOffModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-danger" data-confirm="Write off this loan permanently?"><i class="fas fa-eraser"></i> Confirm Write Off</button>
        </div>
    </form>
</x-modal>
@endif
@endsection