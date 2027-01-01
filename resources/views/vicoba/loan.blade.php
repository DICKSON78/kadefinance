@extends('layouts.app')

@section('title', $loan->loan_no.' - FedhaDesk')

@section('content')
@php $isOpen = $loan->status === 'Open'; @endphp
<x-page-head :title="$loan->loan_no" :subtitle="$loan->member->name.', '.$group->name" :backUrl="route('vicoba.loans', ['group' => $group->id])">
    <x-slot:actions>@if($loan->status === 'Written_Off')
        @can('vicoba.decide')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('restore')"><i class="ph ph-arrow-counter-clockwise"></i> Take the write-off back</button>@endcan
        @if($loan->written_off > $loan->recovered)<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('recover')"><i class="ph ph-money"></i> Money came back</button>@endif
    @elseif($isOpen)
        @can('vicoba.decide')
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('writeoff')">Write off</button>
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('time')"><i class="ph ph-clock-clockwise"></i> More time</button>
        @endcan
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('pay')"><i class="ph ph-money"></i> Receive payment</button>
    @endif </x-slot:actions>
</x-page-head>
<x-hero :of="$loan->member" :title="$loan->member->name" :over="$loan->isEmergency() ? 'Emergency loan' : 'Group loan'" :status="str_replace('_', ' ', $loan->status)" :tone="['Open' => 'blue', 'Paid' => 'green', 'Written_Off' => 'red'][$loan->status] ?? 'gray'" :facts="[['ph-hash', $loan->loan_no], ['ph-users-three', $group->name], ['ph-phone', $loan->member->client?->phone]]" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hand-coins" label="Given" :value="number_format($loan->principal)" :hint2="$loan->disbursed_at->format('d M Y')" />
    <x-stat-card icon="ph-percent" label="Interest" :value="number_format($loan->interest_amount)" :hint2="(float) $loan->interest_rate.'%'" />
    <x-stat-card icon="ph-check-circle" label="Paid" :value="number_format($loan->paid)" :hint2="\App\Support\Money::share($loan->paid, $loan->total_payable, 'of the loan')" />
    <x-stat-card icon="ph-scales" label="Owes" :value="number_format($loan->balance)" :hint2="$loan->status === 'Written_Off' ? 'Written off: '.number_format($loan->written_off).($loan->recovered > 0 ? ', came back: '.number_format($loan->recovered) : '') : ($loan->arrears > 0 && $isOpen ? 'Late: '.number_format($loan->arrears) : ($isOpen ? 'Not late' : 'Nothing more to pay'))" />
</div>
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_22rem] gap-4 items-start">
    <section class="card"><div class="card-header"><h2 class="font-semibold">Payments</h2></div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Date</th><th>How</th><th class="text-right">Amount</th><th class="text-right">Of it interest</th><th></th></tr></thead><tbody>
        @forelse($loan->repayments->sortByDesc('id') as $payment)<tr><td>{{ $payment->paid_at->format('d M Y') }}</td><td>@if($payment->meeting)<a href="{{ route('vicoba.meetings.show', $payment->meeting) }}" class="hover:underline">{{ $payment->note }}</a>@else{{ $payment->note }}@endif</td><td class="text-right tabular-nums">{{ number_format($payment->amount) }}</td><td class="text-right tabular-nums">{{ number_format($payment->interest) }}</td><td class="text-right">@can('vicoba.decide')@if($payment->ledger_id && $loop->first)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="askReason('back', @js(route('vicoba.fund.undo', $payment->ledger_id)), @js('TZS '.number_format($payment->amount).' of '.$payment->paid_at->format('d M Y')))">Take back</button>@endif @endcan</td></tr>
        @empty<tr><td colspan="5" class="text-center py-8 text-gray-500">Nothing is paid yet.</td></tr>@endforelse</tbody></table></div></section>
    <section class="card p-5 text-sm space-y-2"><h2 class="font-semibold text-base mb-1">About the loan</h2>
        @foreach(['Money of' => $loan->isEmergency() ? 'Social fund' : 'Loan fund', 'For' => $loan->purpose ?: 'Not written', 'Weeks' => $loan->term_weeks, 'Each week' => 'TZS '.number_format($loan->weekly_installment), 'Must end by' => $loan->due_at?->format('d M Y'), 'Guarantors' => $guarantors->map->name->implode(', ') ?: 'None', 'Shares held' => 'TZS '.number_format($loan->member->share_capital)] as $label => $text)<div class="flex justify-between gap-4"><span class="text-gray-600">{{ $label }}</span><span class="text-right font-medium">{{ $text }}</span></div>@endforeach
    </section>
</div>
@if($isOpen)
<x-modal id="pay" icon="ph-money" title="Receive payment" subtitle="Brought between meetings"><form method="POST" action="{{ route('vicoba.loans.pay', $loan) }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4"><x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" min="1" max="{{ (float) $loan->balance }}" step="0.01" name="amount" :value="old('amount')" required /></x-field><x-field label="Date" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field>@include('vicoba._place')</div>@include('vicoba._foot', ['id' => 'pay', 'label' => 'Receive'])</form></x-modal>
@can('vicoba.decide')<x-modal id="time" icon="ph-clock-clockwise" title="More time"><form method="POST" action="{{ route('vicoba.loans.time', $loan) }}" class="space-y-4">@csrf<x-field label="Weeks to add" name="weeks" required><x-form.input type="number" min="1" max="104" name="weeks" :value="old('weeks', 4)" required /></x-field><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="with_interest" value="1" checked> Ask interest of {{ (float) $group->config['interest_rate'] }}% on what is still owed</label><x-field label="Why" name="reason" required><x-form.input name="reason" :value="old('reason')" required minlength="3" maxlength="160" /></x-field>@include('vicoba._foot', ['id' => 'time', 'label' => 'Give more time'])</form></x-modal>
<x-modal id="writeoff" icon="ph-x-circle" title="Write the loan off" subtitle="A share of everybody is worth less from today"><form method="POST" action="{{ route('vicoba.loans.writeoff', $loan) }}" class="space-y-4">@csrf<x-field label="Why it will not be paid" name="reason" required><x-form.input name="reason" :value="old('reason')" required minlength="5" maxlength="160" /></x-field>@include('vicoba._foot', ['id' => 'writeoff', 'label' => 'Write off'])</form></x-modal>@endcan
@elseif($loan->status === 'Written_Off')
<x-modal id="recover" icon="ph-money" title="Money came back" subtitle="It belongs to all members, as the loss did"><form method="POST" action="{{ route('vicoba.loans.recover', $loan) }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4"><x-field label="Amount (TZS)" name="amount" required><x-form.input type="number" min="1" max="{{ $loan->written_off - $loan->recovered }}" step="0.01" name="amount" :value="old('amount')" required /></x-field><x-field label="Date" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field>@include('vicoba._place')</div>@include('vicoba._foot', ['id' => 'recover', 'label' => 'Receive'])</form></x-modal>
@can('vicoba.decide')<x-modal id="restore" icon="ph-arrow-counter-clockwise" title="Take the write-off back" subtitle="The member owes the loan again"><form method="POST" action="{{ route('vicoba.loans.restore', $loan) }}" class="space-y-4">@csrf<x-field label="Why" name="reason" required><x-form.input name="reason" required minlength="5" maxlength="160" /></x-field>@include('vicoba._foot', ['id' => 'restore', 'label' => 'Open the loan again'])</form></x-modal>@endcan
@endif
@can('vicoba.decide')<x-reason-form id="back" title="Take this payment back" subtitle="The loan is owed again, and the money leaves the fund" label="Take back" />@endcan
@endsection
