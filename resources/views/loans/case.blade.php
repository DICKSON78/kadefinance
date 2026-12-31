@extends('layouts.app')
@section('title', 'Case of '.$loan->loan_no.' - FedhaDesk')
@section('content')
@php
    $events = ['Opened' => 'The case was opened', 'Worse' => 'The loan got worse', 'Better' => 'The loan got better', 'Assigned' => 'Given to somebody', 'Reminder' => 'Reminder sent', 'Broken' => 'The promise was broken', 'Kept' => 'The promise was kept', 'Hardship' => 'In hardship', 'Resolved' => 'Paid up', 'Closed' => 'Closed'];
    $open = ! $case->closed_on;
@endphp
<x-page-head :title="e($loan->client?->full_name)" :subtitle="'Case of '.$loan->loan_no" back="1" :backUrl="route('loans.late')">
    <x-slot:actions>
        <a href="{{ route('loans.show', $loan) }}" class="kade-btn kade-btn-outline"><i class="ph ph-money-wavy"></i> Loan</a>
        @if($open)
            <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('closeCase')">Close the case</button>
            @if($case->status !== 'Hardship')<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('hardship')"><i class="ph ph-lifebuoy"></i> Hardship</button>
            @elseif(auth()->user()->can('loans.restructure'))<a href="{{ route('loans.restructures', $loan) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrows-clockwise"></i> Give new terms</a>@endif
            <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('followUp')"><i class="ph ph-phone-call"></i> Follow up</button>
        @endif
    </x-slot:actions>
</x-page-head>
<x-hero :of="$loan->client" :title="$loan->client?->full_name ?? $loan->loan_no" over="Late loan" :status="$open ? $case->status : 'Closed'" :tone="$open ? 'amber' : 'gray'" :facts="[['ph-hash', $loan->loan_no], ['ph-phone', $loan->client?->phone], ['ph-map-pin', $loan->client?->address]]" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-clock-countdown" label="Days late" :value="number_format($case->days_late)" :hint2="$case->class" />
    <x-stat-card icon="ph-money-wavy" label="Money late" :value="\App\Support\Money::short($case->amount_late)" hint2="Due and not paid" />
    <x-stat-card icon="ph-megaphone" label="Reminders sent" :value="number_format($case->events->where('event', 'Reminder')->count())" :hint2="$rule ? 'Rule: '.$rule->name : ($open ? 'No rule for these days' : 'The case is closed')" />
    <x-stat-card icon="ph-calendar-check" label="Next step" :value="$case->next_action_on?->format('d M Y') ?? 'None'" hint2="Day to follow up" />
</div>
<div class="grid lg:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <section class="card"><div class="card-header"><h2 class="font-semibold">What happened</h2></div>
        <ul class="divide-y divide-[#EDF0F9] text-sm">
            @forelse($timeline as $row)
                <li class="p-4">
                    @if($followUp = $row['followUp'] ?? null)
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><i class="ph ph-phone-call"></i><strong>{{ $followUp->strategy }}</strong>@if($followUp->outcome)<span class="badge badge-gray">{{ $followUp->outcome }}</span>@endif<span class="text-gray-600">{{ $row['at']?->format('d M Y H:i') }}, {{ $followUp->officer?->name }}</span></div>
                        <p class="mt-1">{{ $followUp->last_action_note }}</p>
                        @if($followUp->promise_date)<p class="mt-1 text-gray-600">Promised TZS {{ number_format($followUp->promise_amount) }} by {{ $followUp->promise_date->format('d M Y') }} <x-promise :state="$followUp->promiseState($loan->repayments->whereNull('reversed_at'))" /></p>@endif
                    @else
                        @php $event = $row['event']; @endphp
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1"><i class="ph {{ $event->event === 'Reminder' ? 'ph-megaphone' : 'ph-info' }}"></i><strong>{{ $events[$event->event] ?? $event->event }}</strong><span class="text-gray-600">{{ $row['at']->format('d M Y H:i') }}{{ $event->user ? ', '.$event->user->name : '' }}, {{ $event->days_late }} days late</span></div>
                        @if($event->note)<p class="mt-1 text-gray-600">{{ $event->note }}</p>@endif
                    @endif
                </li>
            @empty<li><x-empty icon="ph-phone-call" title="Nothing yet" /></li>@endforelse
        </ul>
    </section>
    <aside class="space-y-4">
        <section class="card p-5 text-sm">
            <h2 class="font-semibold mb-3">The case</h2>
            <dl class="space-y-2">
                @foreach(['Phone' => $loan->client?->phone, 'Product' => $loan->product?->name, 'Opened' => $case->opened_on->format('d M Y'), 'Closed' => $case->closed_on?->format('d M Y'), 'Why' => $case->close_reason] as $label => $value)@if($value)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $label }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>@endif @endforeach
                <div class="flex justify-between gap-3"><dt class="text-gray-600">Status</dt><dd>@include('loans._case_status', ['status' => $case->status])</dd></div>
            </dl>
            @if($open)<form method="POST" action="{{ route('loans.cases.assign', $case) }}" class="mt-4 pt-4 border-t border-[#EDF0F9]">@csrf
                <x-field label="Who works on it" name="assigned_to"><x-form.select id="assigned_to" name="assigned_to" onchange="this.form.submit()">@unless($case->assigned_to)<option value="">Nobody</option>@endunless @foreach($staff as $person)<option value="{{ $person->id }}" @selected($person->id === $case->assigned_to)>{{ $person->name }}</option>@endforeach</x-form.select></x-field></form>@endif
        </section>
        @if($earlier->isNotEmpty())<section class="card p-5 text-sm"><h2 class="font-semibold mb-3">Earlier cases of this loan</h2><ul class="space-y-2">@foreach($earlier as $old)<li><a class="text-[#4E5186] hover:underline" href="{{ route('loans.cases.show', $old) }}">{{ $old->opened_on->format('d M Y') }} to {{ $old->closed_on?->format('d M Y') ?? 'now' }}</a></li>@endforeach</ul></section>@endif
    </aside>
</div>
@if($open)
<x-modal id="followUp" icon="ph-phone-call" title="Follow up" subtitle="{{ $loan->client?->full_name }}">@include('loans._follow_up_form')</x-modal>
<x-modal id="hardship" icon="ph-lifebuoy" title="The borrower is in hardship" subtitle="Reminders stop until new terms are decided"><form method="POST" action="{{ route('loans.cases.hardship', $case) }}" class="space-y-4">@csrf
    <x-field label="What happened" name="hardship_reason" required><x-form.textarea id="hardship_reason" name="reason" rows="3" maxlength="255" required></x-form.textarea></x-field>@include('insurer._buttons', ['modal' => 'hardship', 'label' => 'Save'])</form></x-modal>
<x-modal id="closeCase" icon="ph-x-circle" title="Close the case" subtitle="It opens again only if the loan gets worse"><form method="POST" action="{{ route('loans.cases.close', $case) }}" class="space-y-4">@csrf
    <x-field label="Why" name="close_reason" required><x-form.input id="close_reason" name="reason" maxlength="255" placeholder="e.g. Handed to the lawyer" required /></x-field>@include('insurer._buttons', ['modal' => 'closeCase', 'label' => 'Close'])</form></x-modal>
@endif
@endsection
