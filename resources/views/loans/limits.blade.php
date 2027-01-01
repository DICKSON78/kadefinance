@extends('layouts.app')

@section('title', 'Lending limits - FedhaDesk')

@section('content')
<x-page-head title="Lending limits" subtitle="What keeps one borrower from owing more than is safe" />

<form method="POST" action="{{ route('loans.limits.update') }}" class="space-y-4">
    @csrf
    <section class="card">
        <div class="card-header"><h2 class="font-semibold">Every borrower</h2></div>
        <div class="grid sm:grid-cols-2 gap-4 p-5 max-w-3xl">
            <x-field label="The most one borrower may owe (TZS)" name="client_limit" hint="Principal of all loans together. Empty means no limit. A borrower can have a limit of their own." :error="$errors->first('client_limit')"><x-form.input type="number" id="client_limit" name="client_limit" min="1000" step="any" value="{{ old('client_limit', $settings['client_limit']) }}" /></x-field>
            <x-field label="Days to make good a shortfall" name="cure_days" required hint="When collateral becomes worth too little. After that it may be sold." :error="$errors->first('cure_days')"><x-form.input type="number" id="cure_days" name="cure_days" min="0" max="365" value="{{ old('cure_days', $settings['cure_days']) }}" required /></x-field>
        </div>
    </section>
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">Who may get a loan, and how much</h2><p class="text-sm text-gray-600">A new borrower starts small and climbs by paying well. A director may go beyond a step, with a written reason.</p></div></div>
        <div class="p-5 max-w-3xl">@include('loans._ladder_fields')</div>
    </section>
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">Papers a loan needs</h2><p class="text-sm text-gray-600">A loan stops when one is missing. A director may go on, with a written reason. A product can ask for others.</p></div></div>
        <div class="p-5">@include('loans._paper_choices', ['chosen' => old('papers', $papers)])</div>
    </section>
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">What the agreement says when a loan is not repaid</h2><p class="text-sm text-gray-600">Printed in every loan agreement. Read it before you use it.</p></div></div>
        <div class="grid gap-4 p-5 max-w-3xl">
            <x-field label="Costs of recovering the loan" name="recovery_costs" required :error="$errors->first('recovery_costs')"><x-form.textarea id="recovery_costs" name="recovery_costs" rows="3" maxlength="1000" required>{{ old('recovery_costs', $settings['recovery_costs']) }}</x-form.textarea></x-field>
            <x-field label="Days of notice before collateral is sold" name="notice_days" required hint="Mortgaged land and houses always get 60 days." :error="$errors->first('notice_days')"><x-form.input type="number" id="notice_days" name="notice_days" min="1" max="365" value="{{ old('notice_days', $settings['notice_days']) }}" required /></x-field>
        </div>
    </section>
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">How far collateral counts</h2><p class="text-sm text-gray-600">Gold is easy to sell and a house is not, so each kind counts for a different part of its value.</p></div></div>
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th>Kind</th><th>Counts for (% of its value)</th><th>Valid for (days, 0 for always)</th></tr></thead>
            <tbody>@foreach($types as $type)
                <tr><td class="font-medium">{{ $type->name }}</td>
                    <td><div class="w-24 sm:w-32"><x-form.input type="number" name="types[{{ $type->id }}][share]" aria-label="Part of the value of {{ $type->name }}" min="0" max="100" step="any" value="{{ old('types.'.$type->id.'.share', $settings['types'][$type->id]['share'] ?? 100) }}" /></div></td>
                    <td><div class="w-24 sm:w-32"><x-form.input type="number" name="types[{{ $type->id }}][days]" aria-label="Days the value of {{ $type->name }} is good for" min="0" max="3650" value="{{ old('types.'.$type->id.'.days', $settings['types'][$type->id]['days'] ?? 0) }}" /></div></td></tr>
            @endforeach</tbody>
        </table></div>
    </section>
    <button type="submit" class="kade-btn kade-btn-primary">Save</button>
</form>

@if($own->isNotEmpty())
<section class="card mt-4">
    <div class="card-header"><h2 class="font-semibold">Borrowers with their own limit</h2></div>
    <ul class="divide-y divide-[#EDF0F9]">@foreach($own as $client)<li class="px-5 py-3 text-sm flex justify-between gap-4"><a href="{{ route('clients.show', $client) }}" class="font-medium text-[#4E5186] hover:underline">{{ $client->full_name }}</a><span class="tabular-nums">TZS {{ number_format($client->loan_limit) }}</span></li>@endforeach</ul>
</section>
@endif
@endsection
