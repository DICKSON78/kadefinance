@extends('layouts.app')

@section('title', 'Cash Flow - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $figure = fn ($amount) => $amount < 0 ? '('.number_format(abs($amount), 2).')' : number_format((float) $amount, 2);
    $headings = ['Operating' => 'Lending, deposits and running costs', 'Investing' => 'Equipment', 'Financing' => 'Capital and bank loans'];
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Cash Flow" subtitle="Money in and out of cash, bank and mobile money" />

<x-period-filter :period="$period" route="accounting.cash_flow" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print">
    <x-stat-card icon="ph-flag" label="At the start" :value="Money::short($opening)" hint2="Cash, bank and mobile" />
    <x-stat-card icon="ph-arrow-down-left" label="Money in" :value="Money::short($sections->flatten()->sum('money_in'))" hint2="Received in this time" />
    <x-stat-card icon="ph-arrow-up-right" label="Money out" :value="Money::short($sections->flatten()->sum('money_out'))" hint2="Paid in this time" />
    <x-stat-card icon="ph-wallet" label="At the end" :value="Money::short($closing)" :hint2="($net < 0 ? 'Down ' : 'Up ').Money::short(abs($net))" />
</div>

<x-statement title="Cash Flow" :period="$period->label()">
    <table class="invoice-lines">
        <thead><tr><th>What the money was for</th><th class="num">In</th><th class="num">Out</th><th class="num">Net</th></tr></thead>
        <tbody>
            <tr class="is-total"><td>Cash at the start</td><td></td><td></td><td class="num">{{ $figure($opening) }}</td></tr>
            @foreach($headings as $section => $about)
                @php $lines = $sections->get($section, collect()); @endphp
                <tr class="is-section"><td colspan="4">{{ $section }} <span class="font-normal text-gray-600">{{ $about }}</span></td></tr>
                @forelse($lines as $line)
                    <tr>
                        <td class="wrap"><a href="{{ route('accounting.ledger', ['coa_id' => $line->coa_id] + $period->query()) }}">{{ $line->coa->name }}</a></td>
                        <td class="num">{{ $line->money_in > 0 ? $figure($line->money_in) : '' }}</td>
                        <td class="num">{{ $line->money_out > 0 ? $figure($line->money_out) : '' }}</td>
                        <td class="num">{{ $figure($line->money_in - $line->money_out) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="text-gray-600">Nothing in this period</td></tr>
                @endforelse
                <tr class="is-total"><td>Net {{ Str::lower($section) }} cash</td><td class="num">{{ $figure($lines->sum('money_in')) }}</td><td class="num">{{ $figure($lines->sum('money_out')) }}</td><td class="num">{{ $figure($lines->sum('money_in') - $lines->sum('money_out')) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr class="is-grand"><td>Cash at the end</td><td></td><td></td><td class="num">{{ $figure($closing) }}</td></tr></tfoot>
    </table>
</x-statement>
@endsection
