@extends('layouts.app')

@section('title', 'Loan - ' . $loan->loan_no)

@section('content')
@php
    $badges = ['Pending' => 'amber', 'Approved' => 'blue', 'Disbursed' => 'brand', 'Active' => 'green', 'Paid' => 'green', 'Rejected' => 'red', 'Written_Off' => 'gray'];
    $tabs = [
        'details' => ['Loan details', 'ph-info', null],
        'schedule' => ['Repayment schedule', 'ph-invoice', $loan->schedules->count()],
        'payments' => ['Payments', 'ph-money-wavy', $loan->repayments->count()],
        'follow' => ['Follow-up', 'ph-phone-call', $loan->followUps->count()],
        'documents' => ['Documents', 'ph-folder-open', $loan->documents->count()],
        'security' => ['Guarantors and collateral', 'ph-shield-check', collect([$loan->guarantor1, $loan->guarantor2])->filter()->count() + $loan->collaterals->count()],
    ];
    $isOpen = in_array($loan->status, ['Disbursed', 'Active'], true);
    $notPaidOut = in_array($loan->status, ['Pending', 'Approved', 'Rejected'], true);
@endphp
<div x-data="{
        tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : 'details',
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
    }">
    <div :class="tab === 'schedule' && 'no-print'">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-4 no-print">
            <a href="{{ route('loans.index') }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrow-left"></i> Back</a>
            <div class="flex flex-wrap items-center gap-2">
        @if($loan->status === 'Pending' && auth()->user()->can('loans.approve', $loan))
            <button type="button" onclick="openModal('approveModal')" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Approve</button>
            <button onclick="openModal('rejectModal')" class="kade-btn kade-btn-danger">
                <i class="ph ph-x"></i> Reject
            </button>
        @endif
        <x-record-actions kind="loan" :record="$loan" labels />
        @if($loan->status === 'Approved' && auth()->user()->can('loans.disburse'))
            <button onclick="openModal('disburseModal')" class="kade-btn kade-btn-primary">
                <i class="ph ph-money"></i> Disburse Loan
            </button>
        @endif
        @if(in_array($loan->status, ['Disbursed','Active']))
            <a href="{{ route('loans.agreement', $loan) }}" class="kade-btn kade-btn-outline" target="_blank">
                <i class="ph ph-file-pdf"></i> Loan Agreement
            </a>
            @can('loans.restructure')
            <a href="{{ route('loans.restructures', $loan) }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-arrows-clockwise"></i> Restructure
            </a>
            @endcan
            @can('loans.writeoff')
            <button onclick="openModal('writeOffModal')" class="kade-btn kade-btn-danger">
                <i class="ph ph-eraser"></i> Write Off
            </button>
            @endcan
            @can('loans.repay')
            <button onclick="openModal('repayModal')" class="kade-btn kade-btn-primary">
                <i class="ph ph-money-wavy"></i> Receive Payment
            </button>
            @endcan
        @endif
            </div>
        </div>

        <div class="hero-card mb-4">
            <div class="flex flex-col sm:flex-row items-start sm:items-center gap-5">
                <div class="hero-avatar"><i class="ph ph-invoice"></i></div>
                <div class="flex-1 min-w-0">
                    <h1 class="hero-title">{{ $loan->client?->full_name ?? $loan->loan_no }}</h1>
                    <div class="hero-meta">
                        <span><i class="ph ph-hash"></i> {{ $loan->loan_no }}</span>
                        <span><i class="ph ph-package"></i> {{ $loan->product?->name ?? '—' }}</span>
                        <span><i class="ph ph-calendar-blank"></i> Applied {{ $loan->application_date?->format('d M Y') }}</span>
                    </div>
                </div>
                <span class="badge badge-{{ $badges[$loan->status] ?? 'gray' }}">{{ str_replace('_', ' ', $loan->status) }}</span>
            </div>
        </div>

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <x-stat-card icon="ph-tray" label="Applied" value="TZS {{ number_format($loan->applied_amount) }}" />
            <x-stat-card icon="ph-hand-deposit" label="Disbursed" value="TZS {{ number_format($notPaidOut ? 0 : $loan->disbursed_amount) }}" />
            <x-stat-card icon="ph-check-circle" label="Paid" value="TZS {{ number_format($loan->totalPaid) }}" />
            <x-stat-card icon="ph-scales" label="{{ $notPaidOut ? 'To be repaid' : 'Outstanding' }}" value="TZS {{ number_format($loan->outstandingBalance) }}" />
        </div>
    </div>

    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 no-print" role="tablist" aria-label="Loan sections">
        @foreach($tabs as $key => [$label, $icon, $number])
            <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm"
                    :class="tab === '{{ $key }}' && 'active'" :aria-selected="tab === '{{ $key }}'" @click="show('{{ $key }}')">
                <i class="ph {{ $icon }}"></i> {{ $label }}@if($number) <span class="opacity-70">{{ $number }}</span>@endif
            </button>
        @endforeach
    </div>

    <div role="tabpanel" id="panel-details" aria-labelledby="tab-details" x-show="tab === 'details'">
        <div class="grid lg:grid-cols-2 gap-4 items-start">
            <x-section icon="ph-percent" title="Terms">
                <x-show-row icon="ph-package" tone="blue" label="Product" value="{{ $loan->product?->name ?? '—' }}" />
                <x-show-row icon="ph-percent" tone="gold" label="Interest rate" value="{{ $loan->rate_description }}" />
                <x-show-row icon="ph-clock" tone="amber" label="Tenure" value="{{ $loan->tenor }} {{ $loan->tenor_unit }}" />
                <x-show-row icon="ph-hourglass-medium" tone="green" label="Grace (principal / interest)" value="{{ (int) $loan->grace_period_principal }} / {{ (int) $loan->grace_period_interest }} installments" />
                <x-show-row icon="ph-warning" tone="red" label="Late penalty" value="{{ $loan->penalty_description }}" />
                <x-show-row icon="ph-target" tone="gold" label="Purpose" value="{{ $loan->purpose ?? '—' }}" />
            </x-section>
            <x-section icon="ph-calendar-check" title="Dates, fees and people">
                <x-show-row icon="ph-calendar-check" tone="green" label="Application date" value="{{ $loan->application_date?->format('d M Y') }}" />
                <x-show-row icon="ph-calendar-dot" tone="blue" label="Disbursement date" value="{{ $loan->disbursement_date?->format('d M Y') ?? '—' }}" />
                <x-show-row icon="ph-flag-checkered" tone="amber" label="Maturity date" value="{{ $loan->maturity_date?->format('d M Y') ?? '—' }}" />
                <x-show-row icon="ph-receipt" tone="red" label="Processing fee" value="TZS {{ number_format($loan->processing_fee) }}" />
                <x-show-row icon="ph-shield-check" tone="gold" label="Insurance fee" value="TZS {{ number_format($loan->insurance_fee) }}" />
                @foreach($loan->charges as $charge)
                    <x-show-row icon="ph-receipt" tone="amber" label="{{ $charge->charge?->name ?? 'Charge' }}" value="TZS {{ number_format($charge->amount) }}{{ $charge->status === 'Collected' ? '' : ', at payout' }}" />
                @endforeach
                @if($loan->insurance_fee > 0)
                    <x-show-row icon="ph-umbrella" tone="blue" label="Covered by" value="{{ $loan->insurer?->name ?? 'Own cover' }}" />
                @endif
                <x-show-row icon="ph-hand-deposit" tone="green" label="{{ $loan->disbursement_date ? 'Handed to the borrower' : 'To be handed over' }}" value="TZS {{ number_format(($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount) - $loan->deductions()) }}" />
                <x-show-row icon="ph-user-circle" tone="gray" label="Loan officer" value="{{ $loan->loanOfficer?->name ?? $loan->loanOfficer?->email ?? '—' }}" />
                @if($isOpen)
                    <div class="flex flex-wrap gap-2 pt-3 no-print">
                        @if($extraCharges->isNotEmpty() && auth()->user()->can('loans.repay'))
                            <button type="button" onclick="openModal('chargeModal')" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-plus"></i> Add charge</button>
                        @endif
                        @if($loan->insurance_fee > 0 && auth()->user()->can('insurance.view') && $loan->claims->whereIn('status', ['Submitted', 'Approved'])->isEmpty())
                            <a href="{{ route('insurance.claims', ['loan' => $loan->id]) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-umbrella"></i> Insurance claim</a>
                        @endif
                    </div>
                @endif
            </x-section>
        </div>
        @php
            $capacity = $loan->monthlyCapacity();
            $perMonth = $loan->monthlyInstallment();
        @endphp
        <div class="grid lg:grid-cols-2 gap-4 mt-4 items-start">
            <x-section icon="ph-scales" title="Ability to repay">
                <x-show-row icon="ph-coins" tone="green" label="Repayments come from" :value="e($loan->repayment_source) ?: '—'" />
                <x-show-row icon="ph-money" tone="blue" label="Monthly income" :value="$loan->monthly_income === null ? 'Not asked' : 'TZS '.number_format($loan->monthly_income)" />
                @if($capacity !== null)
                    <x-show-row icon="ph-receipt" tone="red" label="Living costs and other loans" :value="'TZS '.number_format($loan->monthly_expenses + $loan->other_installments)" />
                    <x-show-row icon="ph-wallet" tone="gold" label="Left each month" :value="'TZS '.number_format($capacity)" />
                    <x-show-row icon="ph-chart-pie-slice" :tone="$perMonth > $capacity ? 'red' : 'green'" label="Taken by this loan each month" :value="'TZS '.number_format($perMonth).($capacity > 0 ? ', '.round($perMonth / $capacity * 100).'% of what is left' : ', more than what is left')" />
                @endif
            </x-section>
            <x-section icon="ph-user-list" title="Borrower and payout">
                <x-show-row icon="ph-users-three" tone="brand" label="Borrowing as" :value="$loan->client_type === 'group' ? 'Member of '.e($loan->group?->name ?? 'a group') : 'Individual'" />
                <x-show-row icon="ph-tag" tone="gold" label="Sector" :value="e($loan->sector?->name) ?: '—'" />
                <x-show-row icon="ph-hand-deposit" tone="green" label="Pay the loan by" :value="e(implode(', ', array_filter([str_replace('_', ' ', (string) $loan->payout_method), $loan->payout_account]))) ?: '—'" />
                <x-show-row icon="ph-buildings" tone="gray" label="Branch" :value="e($loan->branch?->name) ?: '—'" />
            </x-section>
        </div>
        @if($loan->refinances)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-arrows-merge"></i> Top-up: {{ $loan->disbursement_date ? 'TZS '.number_format($loan->refinanced_amount).' of this loan cleared' : 'pays off' }} <a class="font-medium underline" href="{{ route('loans.show', $loan->refinances) }}">{{ $loan->refinances->loan_no }}</a>{{ $loan->disbursement_date ? '.' : ' when it is paid out.' }}</p>
        @endif
        @if($loan->approval_note)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-note-pencil"></i> Note at approval: {{ $loan->approval_note }}</p>
        @endif
        @foreach($loan->claims as $claim)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-umbrella"></i> Insurance claim {{ $claim->claim_no }} for {{ Str::lower($claim->event) }} on {{ $claim->event_date?->format('d M Y') }}: <strong>{{ $claim->status === 'Submitted' ? 'waiting for an answer' : Str::lower($claim->status) }}</strong>{{ $claim->status === 'Paid' ? ', TZS '.number_format($claim->amount_paid) : '' }}.</p>
        @endforeach
        @if($loan->notes)
            <section class="card p-5 mt-4">
                <h2 class="font-semibold mb-1">Notes</h2>
                <p class="text-sm text-gray-700">{{ $loan->notes }}</p>
            </section>
        @endif
    </div>

    <div role="tabpanel" id="panel-schedule" aria-labelledby="tab-schedule" x-show="tab === 'schedule'" x-cloak>
        @if($loan->schedules->isEmpty())
            <div class="card"><x-empty icon="ph-calendar-x" title="No schedule yet" subtitle="The installments are worked out once the loan is approved." /></div>
        @else
            @include('loans._schedule_invoice')
        @endif
    </div>

    <div role="tabpanel" id="panel-payments" aria-labelledby="tab-payments" x-show="tab === 'payments'" x-cloak>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Payments received</h2></div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead><tr><th>Date</th><th>Receipt</th><th>Paid by</th><th class="text-right">Principal</th><th class="text-right">Interest</th><th class="text-right">Penalty</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($loan->repayments as $repay)
                            <tr>
                                <td>{{ $repay->payment_date?->format('d M Y') }}</td>
                                <td class="text-gray-500">{{ $repay->payment_no }}</td>
                                <td>{{ str_replace('_', ' ', $repay->payment_method) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($repay->principal) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($repay->interest) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($repay->penalty) }}</td>
                                <td class="text-right tabular-nums font-semibold">{{ number_format($repay->amount) }}</td>
                                <td>
                                    @if($repay->reversed_at)
                                        <span class="badge badge-red" title="{{ $repay->reversal_reason }}">Reversed</span>
                                    @else
                                        <span class="badge badge-green">Paid</span>
                                        @if($repay->id === $loan->repayments->whereNull('reversed_at')->max('id') && $repay->state_before && in_array($loan->status, ['Disbursed', 'Active', 'Paid']) && auth()->user()->can('loans.reverse'))
                                            <button type="button" onclick="openModal('reverseModal')" class="kade-btn kade-btn-outline kade-btn-xs ml-1">Reverse</button>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center py-10 text-gray-500">No payments yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div role="tabpanel" id="panel-follow" aria-labelledby="tab-follow" x-show="tab === 'follow'" x-cloak>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Calls, visits and promises</h2>
                @if($isOpen && auth()->user()->can('loans.follow_up'))<button type="button" onclick="openModal('followUp')" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-plus"></i> Add follow-up</button>@endif</div>
            <ol class="divide-y divide-[#EDF0F9]">
                @forelse($loan->followUps as $followUp)
                    <li class="px-5 py-4 text-sm">
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><strong>{{ $followUp->strategy }}</strong><span class="text-gray-600">{{ $followUp->last_action_date?->format('d M Y H:i') }}, {{ $followUp->officer?->name }}</span>@if($followUp->days_overdue > 0)<span class="text-gray-600">{{ $followUp->days_overdue }} days late</span>@endif</div>
                        <div class="flex items-start justify-between gap-3"><p class="mt-1">{{ $followUp->last_action_note }}</p>@if($isOpen)<span class="flex gap-1.5 shrink-0"><x-record-actions kind="follow-up" :record="$followUp" /></span>@endif</div>
                        @if($followUp->promise_date)<p class="mt-1 text-gray-600">Promised TZS {{ number_format($followUp->promise_amount) }} by {{ $followUp->promise_date->format('d M Y') }} <x-promise :state="$followUp->promiseState($loan->repayments->whereNull('reversed_at'))" /></p>@endif
                    </li>
                @empty
                    <li><x-empty icon="ph-phone-call" title="No follow-up yet" subtitle="Record a call or a visit when a payment is late." /></li>
                @endforelse
            </ol>
        </section>
    </div>

    <div role="tabpanel" id="panel-documents" aria-labelledby="tab-documents" x-show="tab === 'documents'" x-cloak>
        @include('partials.documents', ['kind' => 'loan', 'owner' => $loan, 'types' => \App\Models\Document::LOAN_TYPES, 'canAdd' => auth()->user()->can('loans.apply'), 'canDelete' => $loan->status === 'Pending' && auth()->user()->can('loans.apply')])
    </div>

    <div role="tabpanel" id="panel-security" aria-labelledby="tab-security" x-show="tab === 'security'" x-cloak>
        <div class="grid lg:grid-cols-2 gap-4 items-start">
            <x-section icon="ph-handshake" title="Guarantors">
                @forelse(array_filter([$loan->guarantor1, $loan->guarantor2]) as $guarantor)
                    <div class="py-3 border-b border-gray-100 last:border-0 text-sm">
                        <p class="font-semibold">{{ $guarantor->full_name }}@if($guarantor->relationship) <span class="font-normal text-gray-600">{{ $guarantor->relationship }}</span>@endif</p>
                        <p class="text-gray-700">{{ implode(', ', array_filter([$guarantor->phone, $guarantor->address])) }}</p>
                        <p class="text-gray-700">{{ implode(', ', array_filter([$guarantor->occupation, $guarantor->employer, $guarantor->monthly_income ? 'TZS '.number_format($guarantor->monthly_income).' a month' : null, trim($guarantor->id_type.' '.$guarantor->id_number)])) }}</p>
                    </div>
                @empty
                    <p class="text-sm text-gray-600">No guarantors.</p>
                @endforelse
            </x-section>
            <x-section icon="ph-warehouse" title="Collateral" subtitle="{{ $loan->product?->requires_collateral ? 'Required before approval' : 'Items securing this loan' }}">
            @forelse($loan->collaterals as $collateral)
                <div class="flex justify-between items-center py-2.5">
                    <div>
                        <p class="text-sm font-semibold text-gray-900">{{ $collateral->type?->name }} — TZS {{ number_format($collateral->value) }}</p>
                        <p class="text-xs text-gray-400">{{ $collateral->description }}{{ $collateral->document_ref ? ' · ' . $collateral->document_ref : '' }}</p>
                    </div>
                    <span class="flex items-center gap-1.5 shrink-0"><span class="badge badge-{{ $collateral->status === 'Active' ? 'green' : 'gray' }}">{{ $collateral->status === 'Active' ? 'Held' : $collateral->status }}</span><x-record-actions kind="collateral" :record="$collateral" /></span>
                </div>
            @empty
                <p class="text-sm text-gray-400 py-1">No collateral registered.</p>
            @endforelse
                @if(in_array($loan->status, ['Pending', 'Approved', 'Disbursed', 'Active']) && auth()->user()->can('loans.apply'))
                    <button type="button" onclick="openModal('collateralModal')" class="kade-btn kade-btn-outline kade-btn-sm mt-2"><i class="ph ph-plus"></i> Add collateral</button>
                @endif
            </x-section>
        </div>
    </div>
</div>

@if($isOpen && auth()->user()->can('loans.follow_up'))
<x-modal id="followUp" icon="ph-phone-call" title="Follow up" subtitle="{{ $loan->client?->full_name }}">@include('loans._follow_up_form')</x-modal>
@endif

@if($isOpen && $extraCharges->isNotEmpty() && auth()->user()->can('loans.repay'))
<x-modal id="chargeModal" icon="ph-receipt" title="Add charge" subtitle="The borrower pays it now, separately from the installments">
    <form method="POST" action="{{ route('charges.apply') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="loan_id" value="{{ $loan->id }}">
        <div><label class="form-label" for="charge_id">Charge <span class="req">*</span></label><x-form.select id="charge_id" name="charge_id" required>@foreach($extraCharges as $charge)<option value="{{ $charge->id }}">{{ $charge->name }}, TZS {{ number_format($charge->amountOn((float) $loan->disbursed_amount)) }}</option>@endforeach</x-form.select></div>
        <div><label class="form-label" for="charge_method">Paid in <span class="req">*</span></label><x-form.select id="charge_method" name="payment_method" required><option value="Cash">Cash</option><option value="Bank">Bank</option><option value="Mobile_Money">Mobile Money</option></x-form.select></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('chargeModal')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Take charge</button></div>
    </form>
</x-modal>
@endif

@can('loans.disburse')
<!-- Disburse modal -->
<x-modal id="disburseModal" icon="ph-money-wavy" title="Disburse Loan" subtitle="Confirm the disbursement details">
    <form action="{{ route('loans.disburse', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <p class="text-sm text-gray-500">
            Disbursement date: <strong>{{ now()->format('d/m/Y') }}</strong>. Net amount:
            <strong style="color:#4E5186;">TZS {{ number_format($loan->approved_amount - $loan->deductions()) }}</strong>
        </p>
        <div>
            <label class="form-label">Disbursement Date</label>
            <x-form.input type="date" name="disbursement_date" value="{{ now()->toDateString() }}" required/>
        </div>
        <div>
            <label class="form-label">Paid Out Through</label>
            <x-form.select name="payment_method" required>
                <option value="Cash">Cash</option>
                <option value="Bank">Bank</option>
                <option value="Mobile_Money">Mobile Money</option>
            </x-form.select>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('disburseModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Confirm Disbursement</button>
        </div>
    </form>
</x-modal>

@endcan

@can('loans.repay')
<!-- Repay modal -->
<x-modal id="repayModal" icon="ph-money-wavy" title="Receive Payment" subtitle="Amount to clear the loan today (interest to date and penalties included): TZS {{ number_format($payoff) }}">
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
            <label class="form-label">Money above what is due today</label>
            <x-form.select name="excess_to">
                <option value="advance">Pay the next installments in advance</option>
                <option value="reduce_principal">Reduce the principal and the coming installments</option>
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Notes</label>
            <x-form.input type="text" name="notes" placeholder="Reference..."/>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('repayModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Payment</button>
        </div>
    </form>
</x-modal>

@endcan

@if(in_array($loan->status, ['Disbursed','Active']) && auth()->user()->can('loans.writeoff'))
<x-modal id="writeOffModal" icon="ph-eraser" title="Write Off Loan" subtitle="This will charge the outstanding balance to the loan loss provision and close the loan.">
    <form action="{{ route('loans.writeoff', $loan) }}" method="POST">
        @csrf
        <div class="mb-4 p-3 rounded-lg" style="background:#F3F8F7; border:1px solid #B5D0CD;">
            <p class="text-sm font-semibold mb-1" style="color:#4E5186;">Outstanding to write off</p>
            <p class="text-xl font-bold" style="color:#4E5186;">TZS {{ number_format($loan->outstandingBalance) }}</p>
        </div>
        <div>
            <label class="kade-label" for="writeoff_reason">Reason for write-off <span class="text-red-600">*</span></label>
            <x-form.textarea name="reason" id="writeoff_reason" rows="3" placeholder="e.g. Client deceased, fraud, prolonged Loss classification" required></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3 mt-4">
            <button type="button" onclick="closeModal('writeOffModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-danger" data-confirm="Write off this loan permanently?"><i class="ph ph-eraser"></i> Confirm Write Off</button>
        </div>
    </form>
</x-modal>
@endif

@if(in_array($loan->status, ['Pending']) && auth()->user()->can('loans.approve', $loan))
@php
    $share = $loan->installmentShare();
    $allowed = (float) $loan->product?->max_installment_share;
    $overLimit = $allowed > 0 && ($share === null || $share > $allowed);
    $checks = [
        ['Credit score', $score ? $score->score.' out of 100, '.str_replace('_', ' ', $score->rating) : 'Not worked out yet', $score ? $score->rating !== 'High_Risk' : null],
        ['Installment', $share === null ? 'Monthly income is not recorded' : 'TZS '.number_format($loan->monthlyInstallment()).' a month, '.($share > 900 ? 'more than the client keeps' : round($share).'% of what the client keeps').($allowed ? ' (allowed '.$allowed.'%)' : ''), $allowed > 0 ? ! $overLimit : ($share === null ? null : $share <= 100)],
        ['Guarantors', collect([$loan->guarantor1, $loan->guarantor2])->filter()->count().' of '.(int) $loan->product?->requires_guarantors.' required', collect([$loan->guarantor1, $loan->guarantor2])->filter()->count() >= (int) $loan->product?->requires_guarantors],
        ['Collateral', $loan->collaterals->isEmpty() ? ($loan->product?->requires_collateral ? 'Required, none registered' : 'None') : 'TZS '.number_format($loan->collaterals->sum('value')), $loan->product?->requires_collateral ? $loan->collaterals->isNotEmpty() : null],
    ];
    $mayApprove = auth()->user()->approval_limit;
@endphp
<x-modal id="approveModal" icon="ph-check" title="Approve loan" subtitle="{{ $loan->loan_no }}, {{ $loan->client?->full_name }}">
    <form action="{{ route('loans.approve', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <ul class="space-y-2 text-sm">
            @foreach($checks as [$name, $text, $good])
                <li class="flex items-start gap-2">
                    <i class="ph-fill {{ $good === null ? 'ph-info text-gray-500' : ($good ? 'ph-check-circle text-green-700' : 'ph-warning-circle text-red-700') }} text-lg shrink-0"></i>
                    <span><span class="font-medium">{{ $name }}:</span> {{ $text }}</span>
                </li>
            @endforeach
        </ul>
        <x-field label="Amount to approve (TZS)" name="approved_amount" required hint="{{ $mayApprove === null ? 'You may approve less than was asked for.' : 'Your limit is TZS '.number_format($mayApprove).'.' }}">
            <x-form.input type="number" id="approved_amount" name="approved_amount" min="1000" max="{{ (float) $loan->applied_amount }}" step="any" value="{{ old('approved_amount', (float) $loan->applied_amount) }}" required/>
        </x-field>
        <x-field label="{{ $overLimit ? 'Reason for approving above the limit' : 'Note' }}" name="approval_note" :required="$overLimit">
            <x-form.textarea id="approval_note" name="approval_note" rows="2" maxlength="255" :required="$overLimit">{{ old('approval_note') }}</x-form.textarea>
        </x-field>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('approveModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">Approve</button>
        </div>
    </form>
</x-modal>
<x-modal id="rejectModal" icon="ph-x" title="Reject Application" subtitle="The applicant must be told the reason within seven days.">
    <form action="{{ route('loans.reject', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Reason</label>
            <x-form.textarea name="notes" rows="3" required></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('rejectModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-danger">Reject</button>
        </div>
    </form>
</x-modal>
@endif

@can('loans.reverse')
@if($lastRepayment = $loan->repayments->whereNull('reversed_at')->sortByDesc('id')->first())
<x-modal id="reverseModal" icon="ph-arrow-counter-clockwise" title="Reverse Payment {{ $lastRepayment->payment_no }}" subtitle="TZS {{ number_format($lastRepayment->amount) }}. The schedule returns to what it was before this payment.">
    <form action="{{ route('loans.repayments.reverse', $lastRepayment) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Reason</label>
            <x-form.input type="text" name="reason" required placeholder="e.g. Recorded on the wrong loan"/>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('reverseModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-danger">Reverse Payment</button>
        </div>
    </form>
</x-modal>
@endif
@endcan

@can('loans.apply')
<x-modal id="collateralModal" icon="ph-warehouse" title="Add Collateral" subtitle="Recorded in the collateral register">
    <form action="{{ route('loans.collaterals.store', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <div>
            <label class="form-label">Type</label>
            <x-form.select name="collateral_type_id" required>
                @foreach($collateralTypes as $type)
                    <option value="{{ $type->id }}">{{ $type->name }}</option>
                @endforeach
            </x-form.select>
        </div>
        <div>
            <label class="form-label">Description</label>
            <x-form.input type="text" name="description" required placeholder="e.g. Plot 12, Block C, Mbezi"/>
        </div>
        <div>
            <label class="form-label">Value (TZS)</label>
            <x-form.input type="number" name="value" min="1" required/>
        </div>
        <div>
            <label class="form-label">Valuation Date</label>
            <x-form.input type="date" name="valuation_date"/>
        </div>
        <div>
            <label class="form-label">Document Reference</label>
            <x-form.input type="text" name="document_ref" placeholder="Title deed or registration number"/>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('collateralModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">Save</button>
        </div>
    </form>
</x-modal>
@endcan
@endsection
