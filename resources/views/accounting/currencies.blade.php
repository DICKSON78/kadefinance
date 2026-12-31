@extends('layouts.app')
@section('title', 'Currencies - FedhaDesk')
@section('content')
@php
    use App\Services\{Currencies, RateSource}; use App\Support\Money;
    $worth = fn (string $what) => $positions->sum(fn ($one) => $one[$what] * ($one['rate']?->rate ?? 0));
    $old = $positions->filter(fn ($one) => ! $one['rate'] || $one['rate']->starts_on->lt(today()->subDays(Currencies::OLD_AFTER)));
    $figure = fn (float $amount) => number_format($amount, 2);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Currencies" subtitle="The books stay in shillings. Loans and accounts in other currencies follow the rate of the day" back="1" backUrl="{{ route('accounting.overview') }}">
    <x-slot:actions> @if($source !== RateSource::OFF && $followed)<form method="POST" action="{{ route('accounting.currencies.refresh') }}">@csrf<button class="kade-btn kade-btn-outline"><i class="ph ph-arrows-clockwise"></i> Read now</button></form>@endif <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('rateSource')"><i class="ph ph-gear"></i> Where rates come from</button><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newRate')"><i class="ph ph-plus"></i> Write a rate</button> </x-slot:actions>
</x-page-head>
<x-stat-cards data-live="cards" :cards="[
    ['ph-currency-circle-dollar', 'Currencies in use', number_format($positions->count()), $old->isEmpty() ? 'All rates are fresh' : $old->keys()->implode(', ').': the rate is old'],
    ['ph-hand-coins', 'Owed to us', Money::short($worth('owed')), $positions->sum('loans').' '.Str::plural('loan', $positions->sum('loans')).', principal'],
    ['ph-vault', 'Held in accounts', Money::short($worth('held')), 'At the rate of today'],
    ['ph-chart-line-up', $gain < 0 ? 'Lost to exchange this year' : 'Gained from exchange this year', Money::short(abs($gain)), RateSource::NAMES[$source]],
]" />
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Where we stand</h2>@if($source !== RateSource::OFF && $followed) <p class="live-mark" data-live-url="{{ route('accounting.currencies.live') }}" data-live-stamp="{{ $stamp }}" data-live-idle="{{ (int) config('session.lifetime') }}" title="New rates show here by themselves"><span aria-hidden="true"></span><strong>Live</strong> <span data-live-words>Checking</span></p> @endif</div><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th data-mark="ph-currency-circle-dollar">Currency</th><th class="text-right">One is worth (TZS)</th><th>Since</th><th class="text-right">Borrowers owe</th><th class="text-right">We hold</th><th class="text-right">Together (TZS)</th></tr></thead><tbody>
    @forelse($positions as $code => $one)<tr><td><div class="flex items-center gap-3"><x-flag :currency="$code" class="flag-lg" /><div><span class="font-medium">{{ $code }}</span><span class="block text-xs text-gray-600">{{ $names[$code] }}</span></div></div></td><td class="text-right tabular-nums font-semibold"><span data-live="{{ $code }}-rate">{{ $one['rate'] ? $figure($one['rate']->rate) : '—' }}</span></td>
        <td><div data-live="{{ $code }}-since">{{ $one['rate']?->starts_on->format('d M Y') }} @if($old->has($code))<span class="badge badge-amber">Old</span>@endif<span class="block text-xs text-gray-600">{{ $one['rate']?->source ?? ($one['rate'] ? 'Written here' : 'No rate yet') }}</span></div></td>
        <td class="text-right tabular-nums"><div data-live="{{ $code }}-owed">{{ $figure($one['owed']) }}<span class="block text-xs text-gray-600">{{ $one['loans'] }} running, {{ $one['asked'] }} asked for</span></div></td><td class="text-right tabular-nums"><span data-live="{{ $code }}-held">{{ $figure($one['held']) }}</span></td><td class="text-right tabular-nums font-semibold"><span data-live="{{ $code }}-worth">{{ number_format(($one['owed'] + $one['held']) * ($one['rate']?->rate ?? 0)) }}</span></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-currency-circle-dollar" title="Only shillings so far" subtitle="Choose the currencies you use, and their rates come in every day." /></td></tr>@endforelse
</tbody></table></div></section>
@if($loans->total())<div class="mb-4"><x-data-card :rows="$loans" title="Loans in other currencies" :count="$loans->total()"><table class="kade-table">
    <thead><tr><th data-mark="ph-user">Borrower</th><th>Loan</th><th class="text-right">Still owed</th><th class="text-right">In shillings</th><th class="text-right">Rate</th></tr></thead><tbody data-live="loans">
    @foreach($loans as $loan)<tr><td><x-person :of="$loan->client" /></td><td class="whitespace-nowrap"><a class="font-medium hover:underline" href="{{ route('loans.show', $loan) }}">{{ $loan->loan_no }}</a></td><td class="text-right tabular-nums font-semibold whitespace-nowrap"><span class="inline-flex items-center gap-2 align-middle"><x-flag :currency="$loan->currency" />{{ $loan->say($loan->outstanding_balance) }}</span></td><td class="text-right tabular-nums">{{ number_format($loan->outstanding_balance) }}</td><td class="text-right tabular-nums">{{ $figure((float) $loan->fx_rate) }}</td></tr>@endforeach
</tbody></table></x-data-card>@if($loans->hasPages())<div class="mt-4">{{ $loans->links() }}</div>@endif</div>@endif
<x-data-card :rows="$rates" title="Rates so far" :count="$rates->total()"><table class="kade-table">
    <thead><tr><th data-mark="ph-calendar-blank">From</th><th>Currency</th><th class="text-right">Rate (TZS)</th><th>Where it came from</th><th class="text-right">What it changed (TZS)</th></tr></thead><tbody data-live="rates">
    @forelse($rates as $rate)<tr><td class="whitespace-nowrap">{{ $rate->starts_on->format('d M Y') }}</td><td class="font-medium"><span class="inline-flex items-center gap-2 align-middle"><x-flag :currency="$rate->currency" />{{ $rate->currency }}</span></td><td class="text-right tabular-nums font-semibold">{{ $rate->rate < 100 ? number_format($rate->rate, 4) : $figure($rate->rate) }}</td><td>{{ $rate->source ?? 'Written by '.($rate->creator?->name ?? 'somebody who left') }}</td>
        <td class="text-right tabular-nums {{ $rate->gain < 0 ? 'text-red-700' : ($rate->gain > 0 ? 'text-green-700' : '') }}">{{ $rate->gain > 0 ? '+' : '' }}{{ number_format($rate->gain) }}</td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-currency-circle-dollar" title="No rate yet" subtitle="They appear here day by day." /></td></tr>@endforelse
</tbody></table></x-data-card>
@if($rates->hasPages())<div class="mt-4">{{ $rates->links() }}</div>@endif

<x-modal id="newRate" size="lg" icon="ph-currency-circle-dollar" title="Write a rate" subtitle="What borrowers owe and what you hold in this currency follow it at once"><form method="POST" action="{{ route('accounting.currencies.store') }}" class="space-y-4">@csrf<div class="grid sm:grid-cols-2 gap-4">
    <x-field label="Currency" name="currency" required><x-form.select id="currency" name="currency" required>@foreach($names as $code => $name)<option value="{{ $code }}" @selected(old('currency', $followed[0] ?? 'USD') === $code)>{{ $code }}, {{ $name }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Shillings for one unit" name="rate" required :error="$errors->first('rate')"><x-form.input type="number" id="rate" name="rate" min="0.0001" step="any" value="{{ old('rate') }}" required /></x-field>
    <x-field label="From" name="starts_on" required hint="Payments recorded since that day are counted again" :error="$errors->first('starts_on')"><x-form.input type="date" id="starts_on" name="starts_on" max="{{ today()->toDateString() }}" value="{{ old('starts_on', today()->toDateString()) }}" required /></x-field>
    <label class="flex items-start gap-3 text-sm sm:pt-7"><input type="checkbox" name="sure" value="1" class="mt-0.5 size-4"><span>I am sure, even if it is more than 10% away from the last rate</span></label>
</div>@include('insurer._buttons', ['modal' => 'newRate', 'label' => 'Save the rate'])</form></x-modal>
<x-modal id="rateSource" size="lg" icon="ph-globe-hemisphere-west" title="Where rates come from" subtitle="Read by itself every hour. A source publishes a new rate once a day"><form method="POST" action="{{ route('accounting.currencies.source') }}" class="space-y-5">@csrf
    <div class="grid sm:grid-cols-3 gap-3">@foreach([RateSource::OPEN => ['ph-code', 'Open source', 'All currencies in the list, every day'], RateSource::BOT => ['ph-bank', 'Bank of Tanzania', 'The mean it publishes on working days'], RateSource::OFF => ['ph-pencil-line', 'By hand', 'Somebody writes each rate']] as $value => [$icon, $title, $words])
        <label class="reg-option"><input type="radio" name="source" value="{{ $value }}" @checked(old('source', $source) === $value)> <i class="ph {{ $icon }}"></i><span><strong>{{ $title }}</strong><small>{{ $words }}</small></span></label>@endforeach</div>
    <fieldset><legend class="form-label">Currencies you use</legend><div class="grid grid-cols-2 sm:grid-cols-3 gap-2 text-sm">@foreach($names as $code => $name)<label class="flex items-center gap-2"><input type="checkbox" name="currencies[]" value="{{ $code }}" class="size-4" @checked(in_array($code, old('currencies', $followed), true))> <x-flag :currency="$code" /> {{ $code }}, {{ $name }}</label>@endforeach</div></fieldset>
    @include('insurer._buttons', ['modal' => 'rateSource', 'label' => 'Save and read'])</form></x-modal>
@endsection
