@extends('layouts.app')

@section('title', 'Loan - ' . $loan->loan_no)

@section('content')
@php
    $fx = fn ($amount, ?float $rate = null): string => $loan->isForeign() ? $loan->say($amount, $rate).'. ' : '';
    $badges = ['Pending' => 'amber', 'Approved' => 'blue', 'Disbursed' => 'brand', 'Active' => 'green', 'Paid' => 'green', 'Rejected' => 'red', 'Written_Off' => 'gray'];
    $tabs = [
        'details' => ['Loan details', 'ph-info', null],
        'documents' => ['Papers', 'ph-folder-open', $papers ? collect($papers)->whereIn('state', ['accepted', 'waiting'])->count().'/'.count($papers) : $loan->documents->count()],
        'schedule' => ['Repayment schedule', 'ph-invoice', $loan->schedules->count()],
        'payments' => ['Payments', 'ph-coins', $loan->repayments->count()],
        'follow' => ['Follow-up', 'ph-phone-call', $loan->followUps->count()],
        'security' => ['Guarantors and collateral', 'ph-shield-check', collect([$loan->guarantor1, $loan->guarantor2])->filter()->count() + $loan->coBorrowers->count() + $held->count() + $loan->guarantees->count()],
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
            @unless($signing)<button type="button" onclick="{{ $stops ? "document.dispatchEvent(new Event('loan-stopped'))" : "openModal('approveModal')" }}" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Approve</button>@endunless
            <button onclick="openModal('rejectModal')" class="kade-btn kade-btn-danger">
                <i class="ph ph-x"></i> Reject
            </button>
        @endif
        <x-record-actions kind="loan" :record="$loan" labels />
        @if($loan->status === 'Approved' && auth()->user()->can('loans.disburse') && ! collect($signing['steps'] ?? [])->contains(fn ($step) => $step['signature']?->user_id === auth()->id()))
            <button onclick="openModal('disburseModal')" class="kade-btn kade-btn-primary">
                <i class="ph ph-money"></i> Disburse Loan
            </button>
        @endif
        @include('loans._more')
        @if($loan->status !== 'Rejected')<button type="button" class="kade-btn kade-btn-outline" data-look="pdf" data-look-url="{{ route('loans.agreement', $loan) }}" data-look-name="Agreement {{ $loan->loan_no }}"><i class="ph ph-eye"></i> Agreement</button>@endif
        @if(in_array($loan->status, ['Disbursed','Active']))
            
            @can('loans.restructure')
            <button type="button" onclick="openModal('pauseModal')" class="kade-btn kade-btn-outline"><i class="ph ph-pause-circle"></i> Pause payments</button>
            <a href="{{ route('loans.restructures', $loan) }}" class="kade-btn kade-btn-outline">
                <i class="ph ph-arrows-clockwise"></i> Restructure
            </a>
            @endcan
            @can('loans.writeoff')
            <button onclick="openModal('writeOffModal')" class="kade-btn kade-btn-danger" type="button">
                <i class="ph ph-eraser"></i> Write Off
            </button>
            @endcan
            @can('loans.repay')
            <button onclick="openModal('repayModal')" class="kade-btn kade-btn-primary">
                <i class="ph ph-coins"></i> Receive Payment
            </button>
            @endcan
        @elseif($loan->status === 'Written_Off' && $payoff > 0)
            @can('loans.repay')
            <button type="button" onclick="openModal('repayModal')" class="kade-btn kade-btn-primary"><i class="ph ph-coins"></i> Money recovered</button>
            @endcan
        @endif
            </div>
        </div>

        <x-hero :of="$loan->client" level="1" :title="$loan->client?->full_name ?? $loan->loan_no" :over="$loan->product?->name" :status="str_replace('_', ' ', $loan->status)" :tone="$badges[$loan->status] ?? 'gray'"
            :facts="[['ph-hash', $loan->loan_no], ['ph-identification-card', $loan->client?->client_no], ['ph-phone', $loan->client?->phone], ['ph-calendar-blank', 'Applied '.$loan->application_date?->format('d M Y')]]" :profile="$profile" />

        @if($needsStamp)
            <div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>The company stamp is not uploaded.</strong> This loan cannot be approved or paid out until it is.</span>@can('settings.manage')<a href="{{ route('letters.letterhead') }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-seal-check"></i> Upload the stamp</a>@endcan</div>
        @endif
        @if($loan->status === 'Written_Off')
            <div class="notice notice-warning mb-4"><span><strong>Written off on {{ $loan->written_off_at?->format('d M Y') }}.</strong> {{ rtrim((string) $loan->write_off_reason, '. ') }}. The borrower still owes TZS {{ number_format($payoff) }}; TZS {{ number_format($loan->recoveries->whereNull('reversed_at')->sum('amount')) }} has come in since.</span></div>
        @endif
        @if($toReturn > 0)
            <div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>TZS {{ number_format($toReturn, 2) }} belongs to the borrower.</strong> It was paid above what was owed.</span>@can('loans.repay')<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('refundModal')">Give it back</button>@endcan</div>
        @endif
        @if($unusedCover > 0)
            <div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>TZS {{ number_format($unusedCover) }} of the insurance was not used.</strong> The loan ended before its time.</span>@can('loans.repay')<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('coverBackModal')">Give it back</button>@endcan</div>
        @endif
        @if($loan->status === 'Rejected')
            <div class="notice notice-{{ $loan->refused_on && ! $loan->refusal_told_on ? 'warning' : 'info' }} mb-4 flex-wrap justify-between"><span><strong>{{ \App\Models\Loan::REFUSALS[$loan->refusal_reason] ?? 'The application was refused' }}.</strong>
                @if($loan->refusal_told_on)The applicant was told on {{ $loan->refusal_told_on->format('d M Y') }}: {{ mb_strtolower($loan->refusal_told_how) === 'sms' ? 'SMS' : mb_strtolower($loan->refusal_told_how) }}.@elseif($loan->refused_on)Tell the applicant by {{ $loan->refused_on->addDays(\App\Models\Loan::TELL_DAYS)->format('d M Y') }}.@endif</span>
                @can('loans.apply', $loan)<span class="flex flex-wrap gap-2">@foreach(['sw' => 'Barua', 'en' => 'Letter'] as $lang => $label)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" data-look="page" data-look-url="{{ route('loans.refusal', [$loan, 'lang' => $lang]) }}" data-look-name="{{ $label }} {{ $loan->loan_no }}"><i class="ph ph-file-pdf"></i> {{ $label }}</button>@endforeach
                    @if($loan->refused_on && ! $loan->refusal_told_on)<button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('toldModal')">Tell them</button>@endif</span>@endcan</div>
        @endif
        @if($choosesCover && ! $loan->insurance_choice)
            <div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>Ask the borrower about the insurance.</strong> They agree to ours, or bring their own policy. The loan is not paid out before that.</span><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('coverModal')">Write their choice</button></div>
        @endif
        @if($loan->frozen_on)
            <div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>Frozen since {{ $loan->frozen_on->format('d M Y') }}.</strong> {{ $loan->freeze_reason }}. No interest and no late charges are added.</span>@can('loans.restructure')<form method="POST" action="{{ route('loans.unfreeze', $loan) }}" data-confirm="Let the loan run again? The coming installments move on by the days it was frozen.">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Run again</button></form>@endcan</div>
        @endif
        @if($depositDue > 0)
            <div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>The deposit of TZS {{ number_format($depositDue) }} goes back to the borrower.</strong> The loan is over.</span>@can('loans.repay')<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('depositBackModal')">Give it back</button>@endcan</div>
        @endif
        @if($shortfall)
            <div class="notice notice-danger mb-4"><span><strong>The collateral is worth too little.</strong> TZS {{ number_format($shortfall->amount) }} is missing, to be made good by {{ $shortfall->cure_by->format('d M Y') }}.</span></div>
        @endif
        @includeWhen($signing, 'signings._steps', ['state' => $signing, 'stopped' => $stops ? 'loan-stopped' : null, 'what' => $loan->loan_no.', '.$loan->client?->full_name.', TZS '.number_format((float) ($loan->approved_amount ?? $loan->applied_amount)), 'askNote' => $problems !== [] || ((float) $loan->product?->max_installment_share > 0 && ($loan->installmentShare() === null || $loan->installmentShare() > (float) $loan->product->max_installment_share))])
        @if($offer?->is_agreed)
            <div class="notice notice-info mb-4"><span><strong>{{ $offer->client?->full_name }} agreed to the terms</strong> on the client page on {{ $offer->answered_at->format('d M Y, H:i') }}. Number {{ $offer->code }}.@unless($offer->isUntouched()) <strong>This record was changed after that.</strong>@endunless</span></div>
        @elseif($offer)
            <div class="notice notice-warning mb-4"><span><strong>The borrower does not want this loan.</strong> {{ $offer->reason ?: 'No reason was given.' }}</span></div>
        @elseif($offerNeeded)
            <div class="notice notice-warning mb-4"><span><strong>Waiting for the borrower.</strong> The loan can be paid out after they agree to its terms on the client page.</span></div>
        @endif
        @includeWhen($loan->skipRequests->contains('status', 'Waiting') || $maySkip, 'loans._skips', ['skips' => $loan->skipRequests])
        @foreach($notes as $note)
            <div class="notice notice-info mb-2"><span>{{ $note }}</span></div>
        @endforeach
        @foreach($problems as $problem)
            <div class="notice notice-warning mb-2"><span>{{ $problem }}</span></div>
        @endforeach
        @if($paused = $loan->pauses->whereNull('cancelled_at')->first(fn ($pause) => $pause->starts_on->lte(today()) && $pause->endsOn()->gt(today())))
            <div class="notice notice-warning mb-4"><span><strong>Payments are paused until {{ $paused->endsOn()->format('d M Y') }}.</strong> {{ $paused->reason }}</span></div>
        @endif

        <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
            <x-stat-card icon="ph-tray" label="Applied" value="TZS {{ number_format($loan->applied_amount) }}" :hint2="$fx($loan->applied_amount, $loan->rateAtPayout()).$loan->application_date?->format('d M Y')" />
            <x-stat-card icon="ph-hand-deposit" label="Disbursed" value="TZS {{ number_format($notPaidOut ? 0 : $loan->disbursed_amount) }}" :hint2="$notPaidOut ? 'Not paid out yet' : $fx($loan->disbursed_amount, $loan->rateAtPayout()).$loan->disbursement_date?->format('d M Y')" />
            <x-stat-card icon="ph-check-circle" label="Paid" value="TZS {{ number_format($loan->totalPaid) }}" :hint2="\App\Support\Money::share($loan->totalPaid, $loan->totalPaid + $loan->outstandingBalance, 'of the whole loan')" />
            <x-stat-card icon="ph-scales" label="{{ $notPaidOut ? 'To be repaid' : ($loan->status === 'Written_Off' ? 'Still owed' : 'Outstanding') }}" value="TZS {{ number_format($loan->status === 'Written_Off' ? $payoff : $loan->outstandingBalance) }}" :hint2="$fx($loan->status === 'Written_Off' ? $payoff : $loan->outstandingBalance).($loan->maturity_date ? 'Ends '.$loan->maturity_date->format('d M Y') : 'Principal and interest')" />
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
        @php
            $capacity = $loan->monthlyCapacity();
            $perMonth = $loan->monthlyInstallment();
        @endphp
        @includeWhen($loan->givesGoods(), 'loans._goods')
        <div class="card-columns">
            <div>
                <x-section icon="ph-percent" title="Terms">
                    <x-show-row icon="ph-package" tone="blue" label="Product" value="{{ $loan->product?->name ?? '—' }}" />
                    <x-show-row icon="ph-percent" tone="gold" label="Interest rate" value="{{ $loan->rate_description }}" />
                    <x-show-row icon="ph-clock" tone="amber" label="Tenure" value="{{ $loan->tenor }} {{ $loan->tenor_unit }}" />
                    <x-show-row icon="ph-hourglass-medium" tone="green" label="Grace (principal / interest)" value="{{ (int) $loan->grace_period_principal }} / {{ (int) $loan->grace_period_interest }} installments" />
                    <x-show-row icon="ph-warning" tone="red" label="Late penalty" value="{{ $loan->penalty_description }}" />
                    <x-show-row icon="ph-target" tone="gold" label="Purpose" value="{{ $loan->purpose ?? '—' }}" />
                    @if($loan->creditLine)<p class="text-sm pt-3">Taken under <a class="font-medium hover:underline" href="{{ route('loans.credit_lines.show', $loan->creditLine) }}">{{ $loan->creditLine->line_no }}</a></p>@endif
                </x-section>
                <x-section icon="ph-scales" title="Ability to repay">
                    <x-show-row icon="ph-coins" tone="green" label="Repayments come from" :value="e($loan->repayment_source) ?: '—'" />
                    <x-show-row icon="ph-money" tone="blue" label="Monthly income" :value="$loan->monthly_income === null ? 'Not asked' : 'TZS '.number_format($loan->monthly_income)" />
                    @if($capacity !== null)
                        <x-show-row icon="ph-receipt" tone="red" label="Living costs and other loans" :value="'TZS '.number_format($loan->monthly_expenses + $loan->other_installments)" />
                        <x-show-row icon="ph-wallet" tone="gold" label="Left each month" :value="'TZS '.number_format($capacity)" />
                        <x-show-row icon="ph-chart-pie-slice" :tone="$perMonth > $capacity ? 'red' : 'green'" label="Taken by this loan each month" :value="'TZS '.number_format($perMonth).($capacity > 0 ? ', '.round($perMonth / $capacity * 100).'% of what is left' : ', more than what is left')" />
                    @endif
                </x-section>
            </div>
            <div>
                <x-section icon="ph-calendar-check" title="Dates, fees and people">
                    <x-show-row icon="ph-calendar-check" tone="green" label="Application date" value="{{ $loan->application_date?->format('d M Y') }}" />
                    <x-show-row icon="ph-calendar-dot" tone="blue" label="Disbursement date" value="{{ $loan->disbursement_date?->format('d M Y') ?? '—' }}" />
                    <x-show-row icon="ph-flag-checkered" tone="amber" label="Maturity date" value="{{ $loan->maturity_date?->format('d M Y') ?? '—' }}" />
                    @if($loan->isForeign())<x-show-row icon="ph-currency-circle-dollar" tone="blue" label="Currency" :flag="$loan->currency" value="{{ $loan->currency }}, at TZS {{ number_format((float) $loan->fx_rate, 2) }}" />@endif
                    <x-show-row icon="ph-receipt" tone="red" label="Processing fee" value="TZS {{ number_format($loan->processing_fee) }}" />
                    <x-show-row icon="ph-shield-check" tone="gold" label="Insurance fee" value="TZS {{ number_format($loan->insurance_fee) }}" />
                    @foreach($loan->charges as $charge)
                        <x-show-row icon="ph-receipt" tone="amber" label="{{ $charge->charge?->name ?? 'Charge' }}" value="TZS {{ number_format($charge->amount) }}{{ $charge->status === 'Collected' ? '' : ', at payout' }}" />
                    @endforeach
                    @if($loan->insurance_choice === 'Own')
                        <x-show-row icon="ph-umbrella" tone="blue" label="Borrower's own insurance" :value="e($loan->own_insurer).', '.e($loan->own_policy_no).', until '.$loan->own_policy_until?->format('d M Y')" />
                    @elseif($loan->insurance_fee > 0)
                        <x-show-row icon="ph-umbrella" tone="blue" label="Covered by" value="{{ $loan->insurer?->name ?? 'Own cover' }}" />
                    @endif
                    <x-show-row icon="ph-hand-deposit" tone="green" label="{{ $loan->givesGoods() ? ($loan->disbursement_date ? 'Paid to the seller' : 'To be paid to the seller') : ($loan->disbursement_date ? 'Handed to the borrower' : 'To be handed over') }}" value="TZS {{ number_format(($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount) - $loan->deductions()) }}" />
                    <x-show-row icon="ph-user-circle" tone="gray" label="Loan officer" value="{{ $loan->loanOfficer?->name ?? $loan->loanOfficer?->email ?? '—' }}" />
                    @if($loan->originator)
                        <x-show-row icon="ph-megaphone-simple" tone="gold" label="Brought by" :value="e($loan->originator->name).((float) $loan->originator_commission > 0 ? ', commission TZS '.number_format($loan->originator_commission) : '')" />
                    @endif
                    @if($loan->fundingPartner)
                        <x-show-row icon="ph-handshake" tone="blue" :label="$loan->transfers->contains(fn ($transfer) => $transfer->sale_adjustment_id && ! $transfer->return_adjustment_id) ? 'Sold to' : 'Lent together with'" :value="e($loan->fundingPartner->name).', '.(float) $loan->partner_share.'%'" />
                    @endif
                    @if($choosesCover && $loan->insurance_choice)<div class="pt-3 no-print"><button type="button" onclick="openModal('coverModal')" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-umbrella"></i> Change the insurance</button></div>@endif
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
                <x-section icon="ph-user-list" title="Borrower and payout">
                    <x-show-row icon="ph-users-three" tone="brand" label="Borrowing as" :value="$loan->client_type === 'group' ? 'Member of '.e($loan->group?->name ?? 'a group') : 'Individual'" />
                    <x-show-row icon="ph-tag" tone="gold" label="Sector" :value="e($loan->sector?->name) ?: '—'" />
                    <x-show-row icon="ph-hand-deposit" tone="green" :label="$loan->givesGoods() ? 'The seller is paid by' : 'Pay the loan by'" :value="e(implode(', ', array_filter([$loan->payout_provider ? \App\Support\MoneyPlaces::name($loan->payout_method, $loan->payout_provider) : str_replace('_', ' ', (string) $loan->payout_method), $loan->payout_account, $loan->payout_name]))) ?: '—'" />
                    <x-show-row icon="ph-buildings" tone="gray" label="Branch" :value="e($loan->branch?->name) ?: '—'" />
                </x-section>
            </div>
        </div>
        @if($loan->refinances)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-arrows-merge"></i> Top-up: {{ $loan->disbursement_date ? 'TZS '.number_format($loan->refinanced_amount).' of this loan cleared' : 'pays off' }} <a class="font-medium underline" href="{{ route('loans.show', $loan->refinances) }}">{{ $loan->refinances->loan_no }}</a>{{ $loan->disbursement_date ? '.' : ' when it is paid out.' }}</p>
        @endif
        @if($loan->approval_note)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-note-pencil"></i> Note at approval: {{ $loan->approval_note }}</p>
        @endif
        @foreach($loan->decisions as $decision)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-seal-check"></i> {{ $decision->outcome }} by {{ $decision->decided_by_name }} on {{ $decision->decided_at->format('d M Y') }}. <a class="font-medium underline" href="{{ route('loans.decision', [$loan, $decision]) }}">See what it was based on</a></p>
        @endforeach
        @foreach($loan->claims as $claim)
            <p class="card p-4 mt-4 text-sm"><i class="ph ph-umbrella"></i> Insurance claim <a class="font-medium underline" href="{{ route('insurance.claims.show', $claim) }}">{{ $claim->claim_no }}</a> for {{ Str::lower($claim->event) }} on {{ $claim->event_date?->format('d M Y') }}: <strong>{{ $claim->status === 'Submitted' ? 'waiting for an answer' : Str::lower($claim->status) }}</strong>{{ $claim->status === 'Paid' ? ', TZS '.number_format($claim->amount_paid) : '' }}.</p>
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
        @includeWhen((float) $loan->sales_share > 0, 'loans._sales')
        <section class="card">
            @php $lastSequence = $loan->repayments->whereNull('reversed_at')->max('sequence'); @endphp
            <div class="card-header"><h2 class="font-semibold">Payments received</h2></div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap">
                <table class="kade-table">
                    <thead><tr><th>Date</th><th>Receipt</th><th>Paid by</th><th class="text-right">Principal</th><th class="text-right">Interest</th><th class="text-right">Penalty</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
                    <tbody>
                        @forelse($loan->repayments as $repay)
                            <tr>
                                <td>{{ $repay->payment_date?->format('d M Y') }}</td>
                                <td class="text-gray-500">{{ $repay->payment_no }}</td>
                                <td>{{ str_replace('_', ' ', $repay->payment_method) }}@if($repay->reference)<small class="block text-gray-600">{{ $repay->reference }}</small>@endif</td>
                                <td class="text-right tabular-nums">{{ number_format($repay->principal) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($repay->interest) }}</td>
                                <td class="text-right tabular-nums">{{ number_format($repay->penalty) }}</td>
                                <td class="text-right tabular-nums font-semibold">{{ number_format($repay->amount) }}</td>
                                <td>
                                    @if($repay->reversed_at)
                                        <span class="badge badge-red" title="{{ $repay->reversal_reason }}">Reversed</span>
                                    @else
                                        <span class="badge badge-green">Paid</span>
                                        <button type="button" class="kade-btn kade-btn-outline kade-btn-xs ml-1" data-look="pdf" data-look-url="{{ route('loans.repayments.receipt', $repay) }}" data-look-name="Receipt {{ $repay->payment_no }}"><i class="ph ph-printer"></i> Receipt</button>
                                        @if($repay->state_before && ! in_array($repay->payment_method, ['Top_Up', 'Salary'], true) && in_array($loan->status, ['Disbursed', 'Active', 'Paid']) && auth()->user()->can('loans.reverse'))
                                            <button type="button" onclick="reversePayment(@js(route('loans.repayments.reverse', $repay)), @js('Reverse '.$repay->payment_no), @js('TZS '.number_format($repay->amount).' of '.$repay->payment_date?->format('d M Y').'.'.($repay->sequence < $lastSequence ? ' The payments after it are counted again by themselves.' : '')))" class="kade-btn kade-btn-outline kade-btn-xs ml-1">Reverse</button>
                                            @if(in_array($repay->payment_method, ['Bank', 'Mobile_Money', 'Clickpesa'], true))<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" title="The bank or phone company took it back" onclick="document.querySelector('#takenBackModal form').action = @js(route('loans.chargeback', $repay)); document.getElementById('b_amount').value = {{ (float) $repay->amount }}; openModal('takenBackModal')">Taken back</button>@endif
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

    @if($loan->sendings->isNotEmpty() || $loan->recoveries->isNotEmpty() || $loan->pauses->isNotEmpty() || $loan->payouts->isNotEmpty() || $loan->adjustments->isNotEmpty() || $loan->cheques->isNotEmpty() || $loan->standingOrders->isNotEmpty())
    <div x-show="tab === 'payments'" x-cloak class="mt-4 space-y-4">
        @include('loans._changes')
        @if($loan->recoveries->isNotEmpty())
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Recovered after the write-off</h2></div>
            <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
                <thead><tr><th>Date</th><th>Receipt</th><th>Paid by</th><th>Notes</th><th class="text-right">Amount</th><th>Status</th></tr></thead>
                <tbody>@foreach($loan->recoveries as $recovery)
                    <tr><td>{{ $recovery->paid_on->format('d M Y') }}</td><td class="text-gray-600">{{ $recovery->receipt_no }}</td><td>{{ str_replace('_', ' ', $recovery->payment_method) }}</td><td>{{ implode('. ', array_filter([$recovery->reference, $recovery->notes])) ?: '—' }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($recovery->amount) }}</td>
                        <td>@if($recovery->reversed_at)<span class="badge badge-red" title="{{ $recovery->reversal_reason }}">Reversed</span>@else<span class="badge badge-green">Paid</span>@can('loans.reverse') <button type="button" class="kade-btn kade-btn-outline kade-btn-xs ml-1" onclick="reversePayment(@js(route('loans.recoveries.reverse', $recovery)), @js('Reverse '.$recovery->receipt_no), @js('TZS '.number_format($recovery->amount).' leaves the income again.'))">Reverse</button>@endcan @endif</td></tr>
                @endforeach</tbody>
            </table></div>
        </section>
        @endif
        @if($loan->pauses->isNotEmpty())
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Payment pauses</h2></div>
            <ul class="divide-y divide-[#EDF0F9]">@foreach($loan->pauses->sortByDesc('id') as $pause)
                <li class="px-5 py-4 text-sm flex flex-wrap items-center justify-between gap-3"><span><strong>{{ ucfirst($pause->describe()) }}</strong><span class="block text-gray-600">{{ $pause->reason }}. {{ $pause->interest === 'free' ? 'No interest for that time.' : 'TZS '.number_format($pause->interest_added).' interest for that time.' }}</span></span>
                    @if($pause->cancelled_at)<span class="badge badge-gray">Taken back</span>@elseif($isOpen && auth()->user()->can('loans.restructure'))<form method="POST" action="{{ route('loans.pauses.cancel', $pause) }}" data-confirm="Take this pause back? The old dates apply again and payments made since are counted again.">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Take back</button></form>@endif</li>
            @endforeach</ul>
        </section>
        @endif
    </div>
    @endif

    <div role="tabpanel" id="panel-follow" aria-labelledby="tab-follow" x-show="tab === 'follow'" x-cloak>
        <section class="card">
            <div class="card-header"><h2 class="font-semibold">Calls, visits and promises</h2>
                @if($loan->collectionCase && auth()->user()->can('loans.follow_up'))<a href="{{ route('loans.cases.show', $loan->collectionCase) }}" class="kade-btn kade-btn-outline kade-btn-sm">Open the case</a>@endif @if($isOpen && auth()->user()->can('loans.follow_up'))<button type="button" onclick="openModal('followUp')" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-plus"></i> Add follow-up</button>@endif</div>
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
        @if($loan->classification)
            <section class="card mt-4">
                <div class="card-header"><h2 class="font-semibold">Class of risk</h2><span class="text-sm text-gray-600">Now {{ $loan->classification }}</span></div>
                <ol class="divide-y divide-[#EDF0F9]">
                    @forelse($loan->classChanges as $change)
                        <li class="px-5 py-3 text-sm flex flex-wrap items-center gap-x-4 gap-y-1"><span class="w-24 text-gray-600">{{ $change->changed_on->format('d M Y') }}</span><span>@include('loans._class_change')</span><span class="text-gray-600 sm:ml-auto">{{ $change->days_late > 0 ? ($change->reason === 'Days late' ? '' : $change->reason.', ').$change->days_late.' days late' : $change->reason }}, TZS {{ number_format($change->principal) }} owed</span></li>
                    @empty
                        <li class="px-5 py-4 text-sm text-gray-600">No change has been written down yet.</li>
                    @endforelse
                </ol>
            </section>
        @endif
    </div>

    <div role="tabpanel" id="panel-documents" aria-labelledby="tab-documents" x-show="tab === 'documents'" x-cloak>
        @include('loans._papers')
    </div>

    <div role="tabpanel" id="panel-security" aria-labelledby="tab-security" x-show="tab === 'security'" x-cloak>
        @include('loans._security')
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
<x-modal id="disburseModal" size="lg" icon="ph-coins" title="Disburse Loan" subtitle="{{ $loan->givesGoods() ? 'The money goes to '.$loan->vendor?->name.', not to the borrower' : 'Confirm the disbursement details' }}">
    <form action="{{ route('loans.disburse', $loan) }}" method="POST" class="space-y-4">
        @csrf
        <p class="text-sm text-gray-500">
            Disbursement date: <strong>{{ now()->format('d/m/Y') }}</strong>. Net amount:
            <strong style="color:#4E5186;">TZS {{ number_format(($loan->payouts->first()?->amount ?? $loan->approved_amount) - $loan->deductions()) }}</strong>{{ $loan->payouts->isNotEmpty() ? ', the first of '.$loan->payouts->count().' parts' : '' }}
        </p>
        <div>
            <label class="form-label">Disbursement Date</label>
            <x-form.input type="date" name="disbursement_date" value="{{ now()->toDateString() }}" required/>
        </div>
        @include('loans._place_fields', ['id' => 'pay'])
        @if($papersToPay)
            <div class="notice notice-warning"><span><strong>Papers still missing:</strong> {{ implode('; ', $papersToPay) }}.{{ auth()->user()->isAdministrator() ? '' : ' Add them first, or ask a director.' }}</span></div>
            @if(auth()->user()->isAdministrator())<x-field label="Why it is paid out without them" name="papers_note"><x-form.input id="papers_note" name="papers_note" maxlength="255" value="{{ old('papers_note') }}" /></x-field>@endif
        @endif
        <x-field label="First installment on" name="first_due_on" hint="Empty for one {{ \App\Support\LoanPeriods::one($loan->tenor_unit) }} after the payout"><x-form.input type="date" id="first_due_on" name="first_due_on" min="{{ today()->addDay()->toDateString() }}" /></x-field>
        @if($partners->isNotEmpty())
        <div class="grid sm:grid-cols-[1fr_8rem] gap-4" x-data="{ share: '' }">
            <x-field label="Lend together with" name="funding_partner_id"><x-form.select id="funding_partner_id" name="funding_partner_id" @change="share = $event.target.selectedOptions[0].dataset.share ?? ''"><option value="">Our own money only</option>@foreach($partners as $partner)<option value="{{ $partner->id }}" data-share="{{ (float) $partner->share_percent }}">{{ $partner->name }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Its part (%)" name="partner_share"><x-form.input type="number" id="partner_share" name="partner_share" min="1" max="100" step="0.01" x-model="share" ::disabled="share === ''" /></x-field>
        </div>
        @endif
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('disburseModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Confirm Disbursement</button>
        </div>
    </form>
</x-modal>

@endcan

@can('loans.repay')
<!-- Repay modal -->
@php $isLost = $loan->status === 'Written_Off'; @endphp
<x-modal id="repayModal" size="lg" icon="ph-coins" title="{{ $isLost ? 'Money recovered' : 'Receive Payment' }}" subtitle="{{ $isLost ? 'Still owed: TZS '.number_format($payoff).'. The loan stays written off, and this counts as income.' : 'Amount to clear the loan today (interest to date and penalties included): TZS '.number_format($payoff) }}">
    <form action="{{ route('loans.repay', $loan) }}" method="POST" class="space-y-4" x-data="{ method: @js(old('payment_method', 'Cash')) }">
        @csrf
        <div>
            <label class="form-label">Amount (TZS)</label>
            <x-fx-amount :loan="$loan" id="repay_amount" />
        </div>
        <div>
            <label class="form-label">Payment Date</label>
            <x-form.input type="date" name="payment_date" value="{{ now()->toDateString() }}" required/>
        </div>
        <div>
            <label class="form-label">Payment Method</label>
            <x-form.select name="payment_method" x-model="method" required>
                <option value="Cash">Cash</option>
                <option value="Bank">Bank (Transfer/Deposit)</option>
                <option value="Mobile_Money">Mobile (M-Pesa/Tigo Pesa/Airtel)</option>
                @unless($isLost)<option value="Clickpesa">Mobile Money Push (Clickpesa)</option>@endunless
            </x-form.select>
        </div>
        <div x-show="['Bank', 'Mobile_Money'].includes(method)" x-cloak>
            <x-field label="Reference number" name="reference" required hint="On the bank slip or in the phone message. The same number is not taken twice."><x-form.input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}" ::required="['Bank', 'Mobile_Money'].includes(method)" ::disabled="! ['Bank', 'Mobile_Money'].includes(method)" /></x-field>
        </div>
        @unless($isLost)
        <div>
            <label class="form-label">Money above what is due today</label>
            <x-form.select name="excess_to">
                <option value="advance">Pay the next installments in advance</option>
                <option value="reduce_principal">Reduce the principal and the coming installments</option>
            </x-form.select>
        </div>
        @endunless
        <div>
            <label class="form-label">Notes</label>
            <x-form.input type="text" name="notes"/>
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

@if($stops)
@push('scripts')
<script>
    // Said when somebody wants to approve, not before.
    document.addEventListener('loan-stopped', () => showResult(@js(array_values($stops)), 'error', { title: 'This loan cannot be approved yet', @can('clients.manage') link: { text: 'Open the profile', url: @js(route('clients.edit', $loan->client_id)) } @endcan }));
</script>
@endpush
@endif
@if(in_array($loan->status, ['Pending']) && auth()->user()->can('loans.approve', $loan))
@php
    $share = $loan->installmentShare();
    $allowed = (float) $loan->product?->max_installment_share;
    $overLimit = $problems !== [] || ($allowed > 0 && ($share === null || $share > $allowed));
    $checks = [
        ['Credit score', $score ? $score->score.' out of 100, '.str_replace('_', ' ', $score->rating) : 'Not worked out yet', $score ? $score->rating !== 'High_Risk' : null],
        ['Installment', $share === null ? 'Monthly income is not recorded' : 'TZS '.number_format($loan->monthlyInstallment()).' a month, '.($share > 900 ? 'more than the client keeps' : round($share).'% of what the client keeps').($allowed ? ' (allowed '.$allowed.'%)' : ''), $allowed > 0 ? $share !== null && $share <= $allowed : ($share === null ? null : $share <= 100)],
        ['Guarantors', collect([$loan->guarantor1, $loan->guarantor2])->filter()->count().' of '.(int) $loan->product?->requires_guarantors.' required', collect([$loan->guarantor1, $loan->guarantor2])->filter()->count() >= (int) $loan->product?->requires_guarantors],
        ['Collateral', $loan->collaterals->isEmpty() ? ($loan->product?->requires_collateral ? 'Required, none registered' : 'None') : 'TZS '.number_format($loan->collaterals->sum('value')), $loan->product?->requires_collateral ? $loan->collaterals->isNotEmpty() : null],
        ...array_map(fn (string $problem) => ['Limit', $problem, false], $problems),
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
            <x-fx-amount :loan="$loan" id="approved_amount" name="approved_amount" min="1000" :max="(float) $loan->applied_amount" :value="old('approved_amount', (float) $loan->applied_amount)" />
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
            <label class="form-label" for="refusal_reason">Reason <span class="req">*</span></label>
            <x-form.select id="refusal_reason" name="refusal_reason" required><option value="">Choose</option>@foreach(\App\Models\Loan::REFUSALS as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-form.select>
        </div>
        <div>
            <label class="form-label" for="refusal_notes">More about it</label>
            <x-form.textarea id="refusal_notes" name="notes" rows="3"></x-form.textarea>
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('rejectModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-danger">Reject</button>
        </div>
    </form>
</x-modal>
@endif

@can('loans.reverse')
@if($loan->repayments->isNotEmpty() || $loan->recoveries->isNotEmpty())
<x-modal id="reverseModal" icon="ph-arrow-counter-clockwise" title="Reverse payment" subtitle=" ">
    <form action="" method="POST" class="space-y-4">
        @csrf
        <x-field label="Reason" name="reverse_reason" required><x-form.input id="reverse_reason" name="reason" required maxlength="255" placeholder="e.g. Recorded on the wrong loan"/></x-field>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('reverseModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-danger">Reverse</button>
        </div>
    </form>
</x-modal>
@push('scripts')
<script>
    function reversePayment(url, title, about) {
        const modal = document.getElementById('reverseModal');
        modal.querySelector('form').action = url;
        modal.querySelector('.modal-content-header h3, .modal-content-header h2').textContent = title;
        modal.querySelector('.modal-content-header p').textContent = about;
        openModal('reverseModal');
    }
</script>
@endpush
@endif
@endcan

@if($isOpen && auth()->user()->can('loans.restructure'))
<x-modal id="pauseModal" icon="ph-pause-circle" title="Pause payments" subtitle="{{ $loan->loan_no }}, {{ $loan->client?->full_name }}">
    <form method="POST" action="{{ route('loans.pause.store', $loan) }}" class="space-y-4">@csrf @include('loans._pause_fields')
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('pauseModal')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Pause payments</button></div>
    </form>
</x-modal>
@endif

@can('loans.apply')
<x-modal id="collateralModal" size="lg" icon="ph-warehouse" title="Add Collateral" subtitle="Recorded in the collateral register">
    <form action="{{ route('loans.collaterals.store', $loan) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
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
        <x-paper-drop name="photos[]" label="Photos of the item" />
        <div>
            <label class="form-label">Title deed or registration card</label>
            <x-paper-drop name="paper" label="The paper itself" :multiple="false" />
        </div>
        <div class="flex items-center justify-end gap-3">
            <button type="button" onclick="closeModal('collateralModal')" class="kade-btn kade-btn-outline">Cancel</button>
            <button type="submit" class="kade-btn kade-btn-primary">Save</button>
        </div>
    </form>
</x-modal>
@endcan
@include('loans._security_modals')
@include('loans._more_modals')
@if($unusedCover > 0 && auth()->user()->can('loans.repay'))<x-modal id="coverBackModal" icon="ph-umbrella" title="Give unused insurance back" subtitle="{{ $loan->client?->full_name }}"><form method="POST" action="{{ route('loans.refunds.store', $loan) }}" class="space-y-4">@csrf<input type="hidden" name="from_insurance" value="1">@include('loans._refund_fields', ['owed' => $unusedCover, 'accounts' => $ownSavings])@include('insurer._buttons', ['modal' => 'coverBackModal', 'label' => 'Give back'])</form></x-modal>@endif
@includeWhen($choosesCover, 'loans._cover_modal')
@if($loan->status === 'Rejected' && $loan->refused_on && ! $loan->refusal_told_on)<x-modal id="toldModal" icon="ph-chat-text" title="Tell the applicant why" subtitle="{{ $loan->client?->full_name }}"><form method="POST" action="{{ route('loans.refusal.told', $loan) }}" class="space-y-4" x-data="{ how: 'SMS' }">@csrf
    <x-field label="How" name="told_how" required><x-form.select id="told_how" name="told_how" x-model="how">@foreach(\App\Models\Loan::TOLD_HOW as $how)<option>{{ $how }}</option>@endforeach</x-form.select></x-field>
    <p class="text-sm" x-show="how === 'SMS'">The SMS leaves now, in Swahili, with the reason.</p>
    <div x-show="how !== 'SMS'" x-cloak><x-field label="Day" name="told_on" required><x-form.input type="date" id="told_on" name="told_on" value="{{ today()->toDateString() }}" max="{{ today()->toDateString() }}" required /></x-field></div>
    @include('insurer._buttons', ['modal' => 'toldModal', 'label' => 'Save'])</form></x-modal>@endif
@if($depositDue > 0 && auth()->user()->can('loans.repay'))<x-modal id="depositBackModal" icon="ph-vault" title="Give the deposit back" subtitle="{{ $loan->client?->full_name }}"><form method="POST" action="{{ route('loans.refunds.store', $loan) }}" class="space-y-4">@csrf<input type="hidden" name="from_deposit" value="1">@include('loans._refund_fields', ['owed' => $depositDue, 'accounts' => $ownSavings])@include('insurer._buttons', ['modal' => 'depositBackModal', 'label' => 'Give back'])</form></x-modal>@endif
@endsection
