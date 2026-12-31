@extends('layouts.app')
@section('title', 'Credit lines - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'loans'])
@php $tones = ['Waiting' => 'amber', 'Open' => 'green', 'Refused' => 'red', 'Closed' => 'gray']; @endphp
<x-page-head title="Credit lines" subtitle="A limit agreed once, taken in parts when it is needed">@if($products->isNotEmpty())<x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newLine')"><i class="ph ph-plus"></i> New line</button></x-slot:actions> @endif</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-credit-card" label="Open lines" :value="number_format($open->count())" hint2="Can be used now" />
    <x-stat-card icon="ph-hand-coins" label="Taken" :value="'TZS '.number_format($open->sum(fn ($line) => $line->used()))" :hint2="\App\Support\Money::share($open->sum(fn ($line) => $line->used()), $open->sum('limit_amount'), 'of all limits')" />
    <x-stat-card icon="ph-wallet" label="Still free to take" :value="'TZS '.number_format($open->sum(fn ($line) => $line->left()))" hint2="On open lines" />
    <x-stat-card icon="ph-hourglass-medium" label="Waiting for an answer" :value="number_format($waiting)" hint2="New lines asked for" />
</div>
<form method="GET" class="filter-bar flex flex-wrap items-end gap-3">
    <x-field label="Search" name="search"><x-form.input id="search" name="search" value="{{ request('search') }}" placeholder="Borrower or line number" /></x-field>
    <x-field label="Status" name="status"><x-form.select id="status" name="status"><option value="">All</option>@foreach(array_keys($tones) as $status)<option @selected(request('status') === $status)>{{ $status }}</option>@endforeach</x-form.select></x-field>
    <button type="submit" class="kade-btn kade-btn-outline">Show</button>
</form>
<section class="card"><x-list-tools :rows="$lines" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Line</th><th>Borrower</th><th>Product</th><th class="text-right">Limit</th><th class="text-right">Taken</th><th class="text-right">Left</th><th>Ends</th><th></th></tr></thead><tbody>
    @forelse($lines as $line)<tr><td><a class="font-medium hover:underline" href="{{ route('loans.credit_lines.show', $line) }}">{{ $line->line_no }}</a></td><td><x-person :of="$line->client" /></td><td>{{ $line->product?->name }}</td><td class="text-right tabular-nums">{{ number_format($line->limit_amount) }}</td><td class="text-right tabular-nums">{{ number_format($line->used()) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($line->left()) }}</td><td>{{ $line->ends_on->format('d M Y') }}</td><td><span class="badge badge-{{ $tones[$line->status] }}">{{ $line->status }}</span></td></tr>
    @empty<tr><td colspan="8"><x-empty icon="ph-credit-card" title="No credit lines" subtitle="For borrowers who need money often, such as shops that buy stock every week." /></td></tr>@endforelse
</tbody></table></div></section>
<div class="mt-4">{{ $lines->links() }}</div>
@if($products->isNotEmpty())<x-modal id="newLine" icon="ph-credit-card" title="New credit line" size="lg"><form method="POST" action="{{ route('loans.credit_lines.store') }}" class="space-y-4">@csrf
    <x-field label="Borrower" name="client_id" required><x-form.select id="client_id" name="client_id" required><option value="">Choose</option>@foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id', request('client')) == $client->id)>{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach</x-form.select></x-field>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="On the terms of" name="product_id" required><x-form.select id="product_id" name="product_id" required>@foreach($products as $product)<option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>{{ $product->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Limit (TZS)" name="limit_amount" required><x-form.input type="number" id="limit_amount" name="limit_amount" min="1000" step="any" value="{{ old('limit_amount') }}" required /></x-field>
        <x-field label="Starts" name="starts_on" required><x-form.input type="date" id="starts_on" name="starts_on" value="{{ old('starts_on', today()->toDateString()) }}" required /></x-field>
        <x-field label="Ends" name="ends_on" required><x-form.input type="date" id="ends_on" name="ends_on" value="{{ old('ends_on', today()->addYear()->toDateString()) }}" required /></x-field>
    </div>
    <x-field label="Purpose" name="purpose"><x-form.input id="purpose" name="purpose" maxlength="255" value="{{ old('purpose') }}" /></x-field>
    <label class="flex items-center gap-3 text-sm"><input type="checkbox" name="is_revolving" value="1" checked> What is repaid can be taken again</label>
    @include('insurer._buttons', ['modal' => 'newLine', 'label' => 'Save'])</form></x-modal>@endif
@endsection
