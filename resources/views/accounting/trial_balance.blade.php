@extends('layouts.app')

@section('title', 'Trial Balance - FedhaDesk')

@section('content')
@php
    $gap = round($totalDebit - $totalCredit, 2);
    $figure = fn (float $amount) => new \Illuminate\Support\HtmlString(round($amount, 2) == 0 ? '<span class="nil">–</span>' : number_format($amount, 2));
    $day = fn (string $date) => \Carbon\Carbon::parse($date)->format('d M Y');
    $label = $from ? $day($from).' to '.$day($to ?? today()->toDateString()) : 'As at '.$day($to ?? today()->toDateString());
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Trial Balance" subtitle="What was posted to each account" />

<x-date-filter route="accounting.trial_balance" :from="$from" :to="$to" :keep="['branch']">
    <div><label class="form-label" for="branch">Branch</label><x-form.select id="branch" name="branch"><option value="">All</option>@foreach($branches as $item)<option value="{{ $item->id }}" @selected($branch?->is($item))>{{ $item->name }}</option>@endforeach</x-form.select></div>
</x-date-filter>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print">
    <x-stat-card icon="ph-list-numbers" label="Accounts used" :value="number_format($accounts->count())" hint2="With entries posted" />
    <x-stat-card icon="ph-arrow-line-left" label="Total debits" :value="\App\Support\Money::short($totalDebit)" hint2="Sum of the debit side" />
    <x-stat-card icon="ph-arrow-line-right" label="Total credits" :value="\App\Support\Money::short($totalCredit)" hint2="Sum of the credit side" />
    <x-stat-card icon="{{ $gap == 0 ? 'ph-check-circle' : 'ph-warning' }}" label="Difference" :value="$gap == 0 ? 'None' : number_format(abs($gap), 2)" :hint2="$gap == 0 ? 'The books balance' : 'The books do not balance'" />
</div>

<x-statement :title="'Trial Balance'.($branch ? ', '.$branch->name : '')" :period="$label">
    <table class="invoice-lines">
        <thead><tr><th class="w-28">Code</th><th>Account</th><th>Type</th><th class="num">Debit</th><th class="num">Credit</th><th class="num">Balance</th></tr></thead>
        <tbody>
            @forelse($accounts as $account)
                @php $net = $account->debits - $account->credits; @endphp
                <tr>
                    <td>{{ $account->code }}</td>
                    <td class="wrap"><a href="{{ route('accounting.ledger', array_filter(['coa_id' => $account->id, 'from' => $from, 'to' => $to])) }}">{{ $account->name }}</a></td>
                    <td class="text-gray-600">{{ $account->type }}</td>
                    <td class="num">{{ $figure((float) $account->debits) }}</td>
                    <td class="num">{{ $figure((float) $account->credits) }}</td>
                    <td class="num font-medium">{{ number_format(abs($net), 2) }} {{ $net < 0 ? 'Cr' : 'Dr' }}</td>
                </tr>
            @empty
                <tr><td colspan="6"><x-empty icon="ph-scales" title="Nothing posted" subtitle="No journals were posted between these dates." /></td></tr>
            @endforelse
        </tbody>
        @if($accounts->isNotEmpty())
            <tfoot><tr class="is-grand"><td></td><td>Total</td><td></td><td class="num">{{ number_format($totalDebit, 2) }}</td><td class="num">{{ number_format($totalCredit, 2) }}</td><td class="num">{{ $gap == 0 ? 'Balanced' : number_format(abs($gap), 2) }}</td></tr></tfoot>
        @endif
    </table>
</x-statement>
@endsection
