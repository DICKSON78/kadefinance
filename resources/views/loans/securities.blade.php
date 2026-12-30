@extends('layouts.app')
@section('title', 'Shares and bonds - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'loans'])
@php
    $may = auth()->user()->can('securities.manage');
    $isOld = fn ($one) => $one->price_days > 0 && $one->latestPrice && $one->latestPrice->priced_on->copy()->addDays($one->price_days)->lt(today());
    $trading = $securities->where('is_active', true);
@endphp
<x-page-head title="Shares and bonds" subtitle="What borrowers may put up, at the price of the day">@if($may)<x-slot:actions>
    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('newSecurity')"><i class="ph ph-plus"></i> Add</button>
    @if($trading->isNotEmpty())<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('prices')"><i class="ph ph-tag"></i> New prices</button>@endif
</x-slot:actions> @endif</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-chart-line" label="Held today" :value="'TZS '.number_format($securities->sum('held_value'))" hint2="At the latest prices" />
    <x-stat-card icon="ph-shield-check" label="Counts for" :value="'TZS '.number_format($securities->reject($isOld)->sum(fn ($one) => $one->held_value * $one->lent_share / 100))" hint2="What loans can rely on" />
    <x-stat-card icon="ph-clock-countdown" label="Prices too old" :value="number_format($trading->filter($isOld)->count())" hint2="Bring new prices" />
    <x-stat-card icon="ph-list-checks" label="On the list" :value="number_format($securities->count())" :hint2="number_format($trading->count()).' in use'" />
</div>
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-certificate">Name</th><th>Kind</th><th class="text-right">Price</th><th>Of</th><th class="text-right">Lent against</th><th class="text-right">Units held</th><th class="text-right">Worth</th></tr></thead><tbody>
    @forelse($securities as $one)
        <tr><td><a class="font-medium hover:underline" href="{{ route('loans.securities.show', $one) }}">{{ $one->code }}</a> <span class="text-gray-600">{{ $one->name }}</span> @unless($one->is_active)<span class="badge badge-gray">Not taken</span>@endunless</td><td>{{ \App\Models\Security::KINDS[$one->kind] }}</td>
            <td class="text-right tabular-nums">{{ $one->latestPrice ? number_format($one->latestPrice->price, 2) : '—' }}</td><td class="whitespace-nowrap">{{ $one->latestPrice?->priced_on->format('d M Y') }} @if($isOld($one))<span class="badge badge-red">Too old</span>@endif</td>
            <td class="text-right tabular-nums">{{ $one->lent_share }}%</td><td class="text-right tabular-nums">{{ number_format((float) $one->held_units) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format((float) $one->held_value) }}</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-chart-line" title="Nothing on the list" subtitle="Add the shares, bonds or funds you accept, with their price." /></td></tr>@endforelse
</tbody></table></div></section>
@if($may)
    <x-modal id="newSecurity" icon="ph-chart-line" title="Shares or bonds you accept" size="lg"><form method="POST" action="{{ route('loans.securities.store') }}" class="space-y-4">@csrf @include('loans._security_fields', ['security' => null])
        <x-field label="Price of one today (TZS)" name="price" required><x-form.input type="number" id="price" name="price" min="0.0001" step="any" value="{{ old('price') }}" required /></x-field>@include('insurer._buttons', ['modal' => 'newSecurity', 'label' => 'Save'])</form></x-modal>
    <x-modal id="prices" icon="ph-tag" title="New prices" subtitle="Everything held is valued again" size="lg"><form method="POST" action="{{ route('loans.securities.prices') }}" enctype="multipart/form-data" class="space-y-4">@csrf
        <x-field label="Prices of" name="priced_on" required><x-form.input type="date" id="priced_on" name="priced_on" max="{{ today()->toDateString() }}" value="{{ old('priced_on', today()->toDateString()) }}" required /></x-field>
        <div class="grid sm:grid-cols-2 gap-4 max-h-72 overflow-y-auto pr-1">@foreach($trading as $one)<x-field :label="$one->code" :name="'price_'.$one->id"><x-form.input type="number" :id="'price_'.$one->id" name="prices[{{ $one->id }}]" min="0.0001" step="any" :value="old('prices.'.$one->id)" :placeholder="(string) $one->latestPrice?->price" /></x-field>@endforeach</div>
        <x-field label="Or from a file" name="file" hint="CSV with the columns code and price"><input type="file" id="file" name="file" accept=".csv,text/csv" class="kade-input"></x-field>
        @include('insurer._buttons', ['modal' => 'prices', 'label' => 'Save'])</form></x-modal>
@endif
@endsection
