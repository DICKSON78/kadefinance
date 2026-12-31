@extends('layouts.app')
@section('title', 'Where the money is - FedhaDesk')
@section('content')
@php
    use App\Support\Money;
    $n = fn ($amount) => number_format((float) $amount);
    $held = $places->sum('closing');
    $profit = $earned->sum('amount') + $costs->sum('amount') + $losses->sum('amount');
    $gap = collect($proof)->sum(fn ($row) => abs($row['difference']));
    $kinds = $accounts->keyBy('coa_id');
    $shown = $places->filter(fn ($row) => $kinds->has($row['coa']->id) || $row['opening'] != 0 || $row['in'] != 0 || $row['out'] != 0);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Where the money is" subtitle="{{ $period->label() }}, every shilling from the posted books">
    <x-slot:actions><a href="{{ route('accounting.money.accounts') }}" class="kade-btn kade-btn-primary"><i class="ph ph-vault"></i> Accounts and money in</a></x-slot:actions>
</x-page-head>
<x-period-filter :period="$period" route="accounting.money" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-vault" label="Money we hold" :value="Money::short($held)" :hint2="'In '.$shown->count().' accounts'" />
    <x-stat-card icon="ph-hand-deposit" label="Lent out" :value="Money::short($loans['given'])" :hint2="Money::short($loans['closing']).' is still with borrowers'" />
    <x-stat-card icon="ph-arrow-u-down-left" label="Principal back" :value="Money::short($loans['returned'])" :hint2="($loans['given'] > 0 ? round($loans['returned'] / $loans['given'] * 100).'% of what was lent' : 'Nothing was lent')" />
    <x-stat-card icon="{{ $profit < 0 ? 'ph-trend-down' : 'ph-trend-up' }}" :label="$profit < 0 ? 'Loss' : 'Profit'" :value="Money::short(abs($profit))" :hint2="'Losses took '.Money::short(abs($losses->sum('amount')))" />
</div>

<section class="card mb-4">
    <div class="card-header"><div><h2 class="font-semibold">Each account</h2><p class="text-sm text-gray-500">What it held, what came in and went out, and when it was last checked against the bank</p></div></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th data-mark="ph-vault">Account</th><th class="text-right">At the start</th><th class="text-right">Came in</th><th class="text-right">Went out</th><th class="text-right">Now holds</th><th>Checked with the bank</th></tr></thead>
        <tbody>@foreach($shown as $row)
            @php $last = $checked[$row['coa']->id] ?? null; $open = (int) ($unexplained[$row['coa']->id] ?? 0); @endphp
            <tr><td><a href="{{ route('accounting.ledger', ['coa_id' => $row['coa']->id] + $period->query()) }}" class="font-medium hover:underline">{{ $row['coa']->name }}</a><span class="block text-xs text-gray-600">{{ $row['coa']->code }}{{ ($account = $kinds[$row['coa']->id] ?? null) && $account->account_number ? ', '.$account->account_number : '' }}</span></td>
                <td class="text-right tabular-nums">{{ $n($row['opening']) }}</td><td class="text-right tabular-nums text-green-700">{{ $n($row['in']) }}</td><td class="text-right tabular-nums">{{ $n($row['out']) }}</td>
                <td class="text-right tabular-nums font-semibold {{ $row['closing'] < 0 ? 'text-red-700' : '' }}">{{ $n($row['closing']) }}</td>
                <td>@if($open)<a href="{{ route('accounting.reconciliation.create', ['coa_id' => $row['coa']->id]) }}" class="badge badge-red">{{ $open }} not explained</a>@elseif($last)<span class="badge badge-green">Up to {{ $last->ended_at->format('d M Y') }}</span>@else<a href="{{ route('accounting.reconciliation.create', ['coa_id' => $row['coa']->id]) }}" class="badge badge-amber">Never</a>@endif</td></tr>
        @endforeach</tbody>
        <tfoot><tr class="font-semibold"><td>Total</td><td class="text-right tabular-nums">{{ $n($shown->sum('opening')) }}</td><td class="text-right tabular-nums">{{ $n($shown->sum('in')) }}</td><td class="text-right tabular-nums">{{ $n($shown->sum('out')) }}</td><td class="text-right tabular-nums">{{ $n($shown->sum('closing')) }}</td><td></td></tr></tfoot>
    </table></div>
</section>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <section class="card p-5"><h2 class="font-semibold">Where it came from</h2><p class="text-3xl font-medium tracking-tight mt-2 mb-4">{{ Money::short($reasons['in']->sum()) }}</p><x-share-bars :rows="$reasons['in']->filter(fn ($sum) => $sum > 0)" color="#2F5D5B" /></section>
    <section class="card p-5"><h2 class="font-semibold">Where it went</h2><p class="text-3xl font-medium tracking-tight mt-2 mb-4">{{ Money::short($reasons['out']->sum()) }}</p><x-share-bars :rows="$reasons['out']->filter(fn ($sum) => $sum > 0)" color="#F69872" /></section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-4 mb-4">
    <section class="card"><div class="card-header"><div><h2 class="font-semibold">Money with borrowers</h2><p class="text-sm text-gray-500">Principal only</p></div></div>
        <table class="kade-table" data-plain><tbody>
            <tr><td>Owed at the start</td><td class="text-right tabular-nums">{{ $n($loans['opening']) }}</td></tr>
            <tr><td>Lent out</td><td class="text-right tabular-nums">+ {{ $n($loans['given']) }}</td></tr>
            <tr><td>Paid back</td><td class="text-right tabular-nums">− {{ $n($loans['returned']) }}</td></tr>
            <tr><td>Written off or forgiven</td><td class="text-right tabular-nums">− {{ $n($loans['written_off']) }}</td></tr>
            <tr><td>Sold, brought over or corrected</td><td class="text-right tabular-nums">{{ $loans['other'] < 0 ? '−' : '+' }} {{ $n(abs($loans['other'])) }}</td></tr>
            <tr class="font-semibold"><td>Owed at the end</td><td class="text-right tabular-nums">{{ $n($loans['closing']) }}</td></tr>
        </tbody></table></section>
    <section class="card"><div class="card-header"><div><h2 class="font-semibold">Proof that nothing is missing</h2><p class="text-sm text-gray-500">The books against the loans and savings themselves, on {{ $period->end->format('d M Y') }}</p></div><span class="badge badge-{{ $gap < 1 ? 'green' : 'red' }}">{{ $gap < 1 ? 'Agrees' : 'Look into it' }}</span></div>
        <div class="overflow-x-auto" data-plain><table class="kade-table"><thead><tr><th data-mark="ph-scales">What</th><th class="text-right">In the books</th><th class="text-right">On the records</th><th class="text-right">Difference</th></tr></thead><tbody>
            @foreach($proof as $row)<tr><td>{{ $row['what'] }}</td><td class="text-right tabular-nums">{{ $n($row['books']) }}</td><td class="text-right tabular-nums">{{ $n($row['records']) }}</td><td class="text-right tabular-nums font-semibold {{ abs($row['difference']) >= 1 ? 'text-red-700' : 'text-green-700' }}">{{ $n($row['difference']) }}</td></tr>@endforeach
        </tbody></table></div>
        @if($gap >= 1)<p class="px-5 py-4 text-sm text-gray-600">@can('audit.view')<a href="{{ route('audit.index') }}" class="underline">The audit desk</a> shows which loans make the difference.@else Ask the auditor which loans make the difference.@endcan</p>@endif</section>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    @foreach([['What was earned', $earned, 'Nothing was earned.', '#2F5D5B'], ['What it cost to run', $costs, 'No costs.', '#6E72A8'], ['What was lost', $losses, 'No losses in the books.', '#C8432B']] as [$title, $rows, $none, $color])
        <section class="card p-5"><h2 class="font-semibold">{{ $title }}</h2><p class="text-3xl font-medium tracking-tight mt-2 mb-4">{{ Money::short(abs($rows->sum('amount'))) }}</p><x-share-bars :rows="$rows->mapWithKeys(fn ($row) => [$row->name => abs($row->amount)])" :empty="$none" :color="$color" /></section>
    @endforeach
</div>

<section class="card mb-4"><div class="card-header"><div><h2 class="font-semibold">Where money was lost</h2><p class="text-sm text-gray-500">Less what was recovered since</p></div></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th data-mark="ph-warning">What happened</th><th>Where</th><th>Whose work</th><th class="text-right">Times</th><th class="text-right">Amount (TZS)</th></tr></thead><tbody>
        @forelse($lost as $row)<tr><td><a href="{{ $row['link'] }}" class="font-medium hover:underline">{{ $row['what'] }}</a></td><td>{{ $row['where'] }}</td><td>{{ $row['who'] }}</td><td class="text-right tabular-nums">{{ $row['count'] }}</td><td class="text-right tabular-nums font-semibold text-red-700">{{ $n($row['amount']) }}</td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-shield-check" title="No loan was written off and no cash was missing" subtitle="In these dates." /></td></tr>@endforelse
    </tbody></table></div></section>

<section class="card"><div class="card-header"><h2 class="font-semibold">Each branch</h2></div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th data-mark="ph-buildings">Branch</th><th class="text-right">Lent out</th><th class="text-right">Paid back</th><th class="text-right">Earned</th><th class="text-right">Costs</th><th class="text-right">Losses</th><th class="text-right">Profit or loss</th></tr></thead><tbody>
        @forelse($branches as $row)<tr><td class="font-medium">{{ $row['name'] }}</td>@foreach(['given', 'returned', 'income', 'costs', 'losses'] as $key)<td class="text-right tabular-nums">{{ $n($row[$key]) }}</td>@endforeach<td class="text-right tabular-nums font-semibold {{ $row['result'] < 0 ? 'text-red-700' : 'text-green-700' }}">{{ $n($row['result']) }}</td></tr>
        @empty<tr><td colspan="7"><x-empty icon="ph-buildings" title="Nothing in the books for these dates" /></td></tr>@endforelse
    </tbody></table></div></section>
@endsection
