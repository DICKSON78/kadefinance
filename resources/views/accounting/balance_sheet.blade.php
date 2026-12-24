@extends('layouts.app')

@section('title', 'Balance Sheet - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $gap = round($totalAssets - $totalLiabilities - $totalEquity, 2);
    $figure = fn ($amount) => $amount < 0 ? '('.number_format(abs($amount), 2).')' : number_format((float) $amount, 2);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Balance Sheet" subtitle="What the institution owns and owes" />

<x-date-filter route="accounting.balance_sheet" :to="$date->toDateString()" as-of />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print">
    <x-stat-card icon="ph-buildings" label="Assets" :value="Money::short($totalAssets)" hint2="What it owns" />
    <x-stat-card icon="ph-receipt" label="Liabilities" :value="Money::short($totalLiabilities)" hint2="What it owes" />
    <x-stat-card icon="ph-scales" label="Equity" :value="Money::short($totalEquity)" hint2="What belongs to the owners" />
    <x-stat-card icon="{{ $gap == 0 ? 'ph-check-circle' : 'ph-warning' }}" label="Difference" :value="$gap == 0 ? 'None' : number_format(abs($gap), 2)" :hint2="$gap == 0 ? 'The sheet balances' : 'The sheet does not balance'" />
</div>

<x-statement title="Balance Sheet" :period="'As at '.$date->format('d M Y')">
    <table class="invoice-lines">
        <thead><tr><th>Account</th><th class="num">{{ $date->format('d M Y') }}</th><th class="num">{{ $yearBefore->format('d M Y') }}</th></tr></thead>
        <tbody>
            @foreach(['Asset' => 'Assets', 'Liability' => 'Liabilities', 'Equity' => 'Equity'] as $type => $heading)
                <tr class="is-section"><td colspan="3">{{ $heading }}</td></tr>
                @foreach($accounts->get($type, []) as $account)
                    <tr>
                        <td class="wrap"><a href="{{ route('accounting.ledger', ['coa_id' => $account->id, 'to' => $date->toDateString()]) }}">{{ $account->name }}</a></td>
                        <td class="num">{{ $figure($now['accounts']->get($account->id)?->balance ?? 0) }}</td>
                        <td class="num text-gray-600">{{ $figure($earlier['accounts']->get($account->id)?->balance ?? 0) }}</td>
                    </tr>
                @endforeach
                @if($type === 'Equity')
                    <tr><td class="wrap">Profit kept from earlier years</td><td class="num">{{ $figure($now['earnings'] - $now['thisYear']) }}</td><td class="num text-gray-600">{{ $figure($earlier['earnings'] - $earlier['thisYear']) }}</td></tr>
                    <tr><td class="wrap">Profit of the year so far</td><td class="num">{{ $figure($now['thisYear']) }}</td><td class="num text-gray-600">{{ $figure($earlier['thisYear']) }}</td></tr>
                @endif
                <tr class="{{ $type === 'Asset' ? 'is-grand' : 'is-total' }}"><td>Total {{ Str::lower($heading) }}</td><td class="num">{{ $figure($now[$type]) }}</td><td class="num">{{ $figure($earlier[$type]) }}</td></tr>
            @endforeach
        </tbody>
        <tfoot><tr class="is-grand"><td>Liabilities and equity</td><td class="num">{{ $figure($totalLiabilities + $totalEquity) }}</td><td class="num">{{ $figure($earlier['Liability'] + $earlier['Equity']) }}</td></tr></tfoot>
    </table>
</x-statement>
@endsection
