@extends('layouts.app')

@section('title', 'Late Loans - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $officer = request('officer');
@endphp
<x-page-head title="Late loans" subtitle="Who to call today, starting with the loan that has been late the longest"> @can('loans.dunning') <x-slot:actions><a href="{{ route('loans.dunning') }}" class="kade-btn kade-btn-outline"><i class="ph ph-megaphone"></i> Reminders</a></x-slot:actions> @endcan</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-warning" label="Late loans" :value="number_format($totals['loans'])" hint2="With a payment past due" />
    <x-stat-card icon="ph-money-wavy" label="Money late" :value="Money::short($totals['amount'])" hint2="Installments past due" />
    <x-stat-card icon="ph-phone-slash" label="Not contacted yet" :value="number_format($totals['not_contacted'])" :hint2="\App\Support\Money::share($totals['not_contacted'], $totals['loans'], 'of late loans')" />
    <x-stat-card icon="ph-handshake" label="Broken promises" :value="number_format($totals['broken'])" hint2="Promised, then did not pay" />
</div>

<div class="flex flex-wrap items-center gap-2 mb-4">
    @foreach(['all' => 'All', 'mine' => 'Mine', 'due' => 'Next step today', 'not_contacted' => 'Not contacted', 'broken' => 'Broken promises', 'hardship' => 'In hardship'] as $value => $label)
        <a href="{{ route('loans.late', array_filter(['show' => $value === 'all' ? null : $value, 'officer' => $officer])) }}" class="kade-chip !px-4 !py-2 !text-sm {{ $show === $value ? 'active' : '' }}">{{ $label }}</a>
    @endforeach
    <form method="GET" class="w-full sm:w-60 sm:ml-auto">
        @if($show !== 'all')<input type="hidden" name="show" value="{{ $show }}">@endif
        <x-form.select name="officer" aria-label="Loan officer"><option value="">All loan officers</option>@foreach($officers as $item)<option value="{{ $item->id }}" @selected($officer == $item->id)>{{ $item->name }}</option>@endforeach</x-form.select>
    </form>
</div>

<section class="card">
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Borrower</th><th class="text-right">Days late</th><th class="text-right">Amount late (TZS)</th><th>Last contact</th><th>Promise</th><th>Case</th><th></th></tr></thead>
            <tbody>
                @forelse($loans as $row)
                    @php $loan = $row['loan']; @endphp
                    <tr>
                        <td><span class="font-medium">{{ $loan->client?->full_name }}</span>
                            <span class="block text-xs text-gray-600"><a href="{{ route('loans.show', $loan) }}" class="text-[#4E5186] hover:underline">{{ $loan->loan_no }}</a>@if($loan->client?->phone), <a href="tel:{{ $loan->client->phone }}" class="hover:underline">{{ $loan->client->phone }}</a>@endif</span></td>
                        <td class="text-right"><span class="badge badge-{{ $row['days'] > 30 ? 'red' : 'amber' }}">{{ $row['days'] }}</span></td>
                        <td class="text-right tabular-nums font-semibold">{{ number_format($row['amount']) }}</td>
                        <td class="!whitespace-normal min-w-56">@if($row['last'])<span class="text-xs text-gray-600">{{ $row['last']->strategy }}, {{ $row['last']->last_action_date?->format('d M') }}</span><span class="block">{{ Str::limit($row['last']->last_action_note, 90) }}</span>@else<span class="text-gray-600">Never</span>@endif</td>
                        <td>@if($row['promise'])<x-promise :state="$row['promise']" /><span class="block text-xs text-gray-600 mt-1">{{ number_format($row['last']->promise_amount) }} by {{ $row['last']->promise_date->format('d M') }}</span>@endif</td>
                        <td>@if($row['case'])<a href="{{ route('loans.cases.show', $row['case']) }}">@include('loans._case_status', ['status' => $row['case']->status])</a>@endif<span class="block text-xs text-gray-600 mt-1">{{ $row['case']?->assignee?->name ?? $loan->loanOfficer?->name }}@if($row['case']?->next_action_on), {{ $row['case']->next_action_on->format('d M') }}@endif</span></td>
                        <td class="text-right">@can('loans.follow_up')<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="followUp(@js(route('loans.follow_ups.store', $loan)), @js($loan->client?->full_name.', '.$loan->loan_no))">Follow up</button>@endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="ph-check-circle" title="Nothing here" subtitle="{{ $show === 'all' ? 'Every borrower has paid what was due.' : 'No late loan matches this choice.' }}" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

@can('loans.follow_up')
    <x-modal id="followUp" icon="ph-phone-call" title="Follow up" subtitle=" ">@include('loans._follow_up_form', ['loan' => null])</x-modal>
    @push('scripts')
    <script>
        function followUp(url, name) {
            document.querySelector('#followUp form').action = url;
            document.querySelector('#followUp .modal-content-header p').textContent = name;
            openModal('followUp');
        }
    </script>
    @endpush
@endcan
@endsection
