@extends('layouts.app')

@section('title', 'Sell loans - FedhaDesk')

@section('content')
<x-page-head title="Sell loans" subtitle="Only loans that are running, paid out in full and all ours are listed" :backUrl="route('accounting.sold_loans')" />

@if($partners->isEmpty())
<section class="card"><x-empty icon="ph-handshake" title="Add the investor first" subtitle="An investor is kept with the lending partners, with a running account of what is owed." /><p class="text-center pb-6"><a href="{{ route('accounting.partners') }}" class="kade-btn kade-btn-primary">Lending partners</a></p></section>
@else
<form method="GET" class="flex flex-wrap items-end gap-3 mb-4">
    <div class="w-56"><x-field label="Product" name="product_id"><x-form.select id="product_id" name="product_id"><option value="">All products</option>@foreach($products as $product)<option value="{{ $product->id }}" @selected(($chosen['product_id'] ?? null) == $product->id)>{{ $product->name }}</option>@endforeach</x-form.select></x-field></div>
    <div class="w-44"><x-field label="Late by at most (days)" name="late"><x-form.input type="number" id="late" name="late" min="0" max="3650" value="{{ $chosen['late'] ?? '' }}" /></x-field></div>
    <button type="submit" class="kade-btn kade-btn-outline">Show</button>
</form>

<form method="POST" action="{{ route('accounting.sold_loans.store') }}" x-data="{ picked: @js(array_map('strval', old('loans', isset($chosen['loan']) ? $loans->pluck('id')->all() : []))), owed: @js($loans->pluck('owed', 'id')->map(fn ($owed) => (float) $owed)), all: @js($loans->pluck('id')->map(fn ($id) => (string) $id)), share: @js(old('share_percent', 100)), price: @js(old('price_percent', 100)),
    get principal() { return Math.round(this.picked.reduce((sum, id) => sum + (this.owed[id] ?? 0), 0) * this.share / 100) } }" class="grid lg:grid-cols-3 gap-4 items-start [&>*]:min-w-0">@csrf
    <section class="card lg:col-span-2"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table" data-plain>
        <thead><tr><th class="w-10"><input type="checkbox" aria-label="Choose all" :checked="picked.length === all.length && all.length > 0" @change="picked = $event.target.checked ? [...all] : []"></th><th>Loan</th><th>Borrower</th><th>Product</th><th class="text-right">Rate</th><th class="text-right">Days late</th><th class="text-right">Principal owed</th></tr></thead>
        <tbody>@forelse($loans as $loan)
            <tr><td><input type="checkbox" name="loans[]" value="{{ $loan->id }}" x-model="picked" aria-label="Choose {{ $loan->loan_no }}"></td><td><a href="{{ route('loans.show', $loan) }}" class="font-medium text-[#4E5186] hover:underline">{{ $loan->loan_no }}</a></td><td><x-person :of="$loan->client" /></td><td>{{ $loan->product?->name }}</td><td class="text-right tabular-nums">{{ (float) $loan->interest_rate }}%</td><td class="text-right tabular-nums">{{ (int) $loan->days_overdue }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($loan->owed) }}</td></tr>
        @empty<tr><td colspan="7"><x-empty icon="ph-money-wavy" title="No loan can be sold" subtitle="Loans shared with a partner, or with parts still to pay out, are left out." /></td></tr>@endforelse</tbody>
    </table></div>
    @if($loans->count() === 200)<p class="px-5 py-3 text-sm text-gray-600">The first 200 are shown. Use the filters to see others.</p>@endif</section>

    <section class="card p-5 space-y-4">
        <h2 class="font-semibold">Terms</h2>
        <x-field label="Investor" name="funding_partner_id" required><x-form.select id="funding_partner_id" name="funding_partner_id" required>@foreach($partners as $partner)<option value="{{ $partner->id }}" @selected(old('funding_partner_id') == $partner->id)>{{ $partner->name }}</option>@endforeach</x-form.select></x-field>
        <div class="grid grid-cols-2 gap-4">
            <x-field label="Part sold (%)" name="share_percent" required><x-form.input type="number" id="share_percent" name="share_percent" min="0.01" max="100" step="0.01" x-model="share" required /></x-field>
            <x-field label="Price (%)" name="price_percent" required hint="Of the principal"><x-form.input type="number" id="price_percent" name="price_percent" min="0.001" max="200" step="0.001" x-model="price" required /></x-field>
            <x-field label="Interest it gets (%)" name="interest_percent" required hint="The rest is our pay for the work"><x-form.input type="number" id="interest_percent" name="interest_percent" min="0" max="100" step="0.01" value="{{ old('interest_percent', 100) }}" required /></x-field>
            <x-field label="Fees it gets (%)" name="fee_percent" required hint="Fees and late charges"><x-form.input type="number" id="fee_percent" name="fee_percent" min="0" max="100" step="0.01" value="{{ old('fee_percent', 0) }}" required /></x-field>
        </div>
        <x-field label="Day of the sale" name="sells_on" required hint="On a later day it is carried out by itself, at what is owed then"><x-form.input type="date" id="sells_on" name="sells_on" min="{{ today()->toDateString() }}" value="{{ old('sells_on', today()->toDateString()) }}" required /></x-field>
        <dl class="text-sm space-y-2 border-t border-[#EDF0F9] pt-4">
            <div class="flex justify-between"><dt>Loans</dt><dd class="font-semibold tabular-nums" x-text="picked.length"></dd></div>
            <div class="flex justify-between"><dt>Principal sold</dt><dd class="font-semibold tabular-nums" x-text="'TZS ' + principal.toLocaleString('en-US')"></dd></div>
            <div class="flex justify-between"><dt>Price</dt><dd class="font-semibold tabular-nums" x-text="'TZS ' + Math.round(principal * price / 100).toLocaleString('en-US')"></dd></div>
        </dl>
        <p class="text-sm text-gray-600">From that day the investor gets its part of every payment, also of interest that was late or already earned. Set the price with that in mind.</p>
        <button type="submit" class="kade-btn kade-btn-primary w-full justify-center" :disabled="! picked.length">Sell</button>
    </section>
</form>
@endif
@endsection
