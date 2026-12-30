@extends('layouts.app')

@section('title', 'Agents and brokers - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Intermediary;
    use App\Services\Insurance\Rating;
    $blank = ['url' => route('ins.intermediaries.store'), 'id' => '', 'name' => '', 'kind' => 'Agent', 'licence_no' => '', 'licence_expires_on' => '', 'phone' => '', 'email' => '', 'commission_rate' => '', 'withholding_rate' => '0', 'is_active' => true];
@endphp
@include('partials.module-tabs', ['module' => 'ins'])
<div x-data="{ row: @js($blank), edit(row) { this.row = { ...@js($blank), ...row }; openModal('intermediary'); } }">
    <x-page-head title="Agents and brokers" subtitle="Who sells for you and whether their licence is valid">
        <x-slot:actions>@can('ins.setup')<button type="button" class="kade-btn kade-btn-primary" @click="edit({})"><i class="ph ph-plus"></i> Add</button>@endcan</x-slot:actions>
    </x-page-head>
    <x-stat-cards :cards="$cards" />
    <section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th data-mark="person">Name</th><th>Phone</th><th>Licence</th><th class="text-right">Commission</th><th class="text-right">Tax held back</th><th class="text-right">Policies in force</th><th></th></tr></thead>
        <tbody>@forelse($intermediaries as $one)
            <tr><td><span class="font-medium">{{ $one->name }}</span><span class="block text-xs text-gray-600">{{ $one->kind }}{{ $one->is_active ? '' : ', stopped' }}</span></td><td>{{ $one->phone ?? '—' }}</td>
            <td>{{ $one->licence_no ?? '—' }}@if($one->licence_expires_on)<span class="block"><span class="badge {{ $one->licenceExpired() ? 'badge-red' : ($one->licence_expires_on->lte(today()->addDays(60)) ? 'badge-amber' : 'badge-green') }}">{{ $one->licenceExpired() ? 'Expired' : 'Until' }} {{ $one->licence_expires_on->format('d M Y') }}</span></span>@endif</td>
            <td class="text-right">{{ $one->commission_rate === null ? 'By product' : Rating::percent($one->commission_rate) }}</td><td class="text-right">{{ Rating::percent($one->withholding_rate) }}</td><td class="text-right tabular-nums">{{ $one->in_force_count }}</td>
            <td class="text-right">@can('ins.setup')<button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit {{ $one->name }}" @click="edit(@js(['url' => route('ins.intermediaries.update', $one), 'id' => $one->id, 'licence_expires_on' => $one->licence_expires_on?->toDateString() ?? '', 'commission_rate' => $one->commission_rate === null ? '' : (float) $one->commission_rate, 'withholding_rate' => (float) $one->withholding_rate, 'is_active' => $one->is_active] + array_map('strval', $one->only(['name', 'kind', 'licence_no', 'phone', 'email']))))"><i class="ph ph-pencil-simple"></i></button> <x-record-actions kind="ins-intermediary" :record="$one" />@endcan</td></tr>
        @empty<tr><td colspan="7"><x-empty icon="ph-handshake" title="No agents or brokers yet" subtitle="Leave this empty when the company sells by itself." /></td></tr>@endforelse</tbody>
    </table></div></section>
    @can('ins.setup')
        <x-modal id="intermediary" icon="ph-handshake" title="Agent or broker" size="lg"><form method="POST" :action="row.url" class="space-y-4">@csrf<template x-if="row.id"><input type="hidden" name="_method" value="PUT"></template>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Name" name="i_name" required><x-form.input id="i_name" name="name" x-model="row.name" required /></x-field>
                <x-field label="Kind" name="i_kind" required><x-form.select id="i_kind" name="kind" x-model="row.kind" required>@foreach(Intermediary::KINDS as $kind)<option>{{ $kind }}</option>@endforeach</x-form.select></x-field>
                <x-field label="Licence number" name="i_licence"><x-form.input id="i_licence" name="licence_no" x-model="row.licence_no" /></x-field>
                <x-field label="Licence ends on" name="i_expires"><x-form.input type="date" id="i_expires" name="licence_expires_on" x-model="row.licence_expires_on" /></x-field>
                <x-field label="Phone" name="i_phone"><x-form.input type="tel" id="i_phone" name="phone" x-model="row.phone" /></x-field>
                <x-field label="Email" name="i_email"><x-form.input type="email" id="i_email" name="email" x-model="row.email" /></x-field>
                <x-field label="Commission (%)" name="i_commission" hint="Blank uses the rate of each product"><x-form.input type="number" id="i_commission" name="commission_rate" min="0" max="100" step="0.0001" x-model="row.commission_rate" /></x-field>
                <x-field label="Tax held back from commission (%)" name="i_tax" required><x-form.input type="number" id="i_tax" name="withholding_rate" min="0" max="100" step="0.0001" x-model="row.withholding_rate" required /></x-field>
            </div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" :checked="row.is_active"> May sell for the company</label>
            @include('insurer._buttons', ['modal' => 'intermediary', 'label' => 'Save'])
        </form></x-modal>
    @endcan
</div>
@endsection
