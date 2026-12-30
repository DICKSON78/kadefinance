@extends('layouts.app')

@section('title', 'Income Statement - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $net = $totalIncome - $totalExpenses;
    $earlierTotals = ['Income' => $earlier->where('type', 'Income')->sum('balance'), 'Expense' => $earlier->where('type', 'Expense')->sum('balance')];
    $totals = ['Income' => $totalIncome, 'Expense' => $totalExpenses];
    // Accountants write a figure below zero in brackets.
    $figure = fn ($amount) => $amount < 0 ? '('.number_format(abs($amount), 2).')' : number_format((float) $amount, 2);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Income Statement" subtitle="What was earned and spent" />

<x-period-filter :period="$period" route="accounting.income_statement" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print">
    <x-stat-card icon="ph-trend-up" label="Income" :value="Money::short($totalIncome)" hint2="Earned in this time" />
    <x-stat-card icon="ph-trend-down" label="Expenses" :value="Money::short($totalExpenses)" :hint2="\App\Support\Money::share($totalExpenses, $totalIncome, 'of income')" />
    <x-stat-card icon="ph-coins" label="{{ $net < 0 ? 'Loss' : 'Profit' }}" :value="Money::short(abs($net))" hint2="Income, less expenses" />
    <x-stat-card icon="ph-percent" label="Spent of income" :value="$totalIncome > 0 ? round($totalExpenses / $totalIncome * 100).'%' : '—'" hint2="Expenses against income" />
</div>

<x-statement title="Income Statement" :period="$period->label()">
    <table class="invoice-lines">
        <thead><tr><th>Account</th><th class="num">This period</th><th class="num">Period before</th></tr></thead>
        <tbody>
            @foreach(['Income' => 'Income', 'Expense' => 'Expenses'] as $type => $heading)
                <tr class="is-section"><td colspan="3">{{ $heading }}</td></tr>
                @forelse($accounts->get($type, []) as $account)
                    <tr>
                        <td class="wrap"><a href="{{ route('accounting.ledger', ['coa_id' => $account->id] + $period->query()) }}">{{ $account->name }}</a></td>
                        <td class="num">{{ $figure($now->get($account->id)?->balance ?? 0) }}</td>
                        <td class="num text-gray-600">{{ $figure($earlier->get($account->id)?->balance ?? 0) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3" class="text-gray-600">Nothing posted</td></tr>
                @endforelse
                <tr class="is-total"><td>Total {{ Str::lower($heading) }}</td><td class="num">{{ $figure($totals[$type]) }}</td><td class="num">{{ $figure($earlierTotals[$type]) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr class="is-grand"><td>{{ $net < 0 ? 'Net loss' : 'Net profit' }}</td><td class="num">{{ $figure($net) }}</td><td class="num">{{ $figure($earlierTotals['Income'] - $earlierTotals['Expense']) }}</td></tr></tfoot>
    </table>
    <x-slot:footer>The period before is {{ $before->label() }}. {{ auth()->user()->institution?->isInsurer() ? 'Premium counts as income over the days of cover once the month is closed.' : 'Interest counts as income when it is paid.' }}</x-slot:footer>
</x-statement>
@endsection
