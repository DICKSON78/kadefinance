@extends('layouts.app')

@section('title', 'Claim checks - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\ClaimRule;
    $checks = ClaimRule::CHECKS;
    $blank = ['url' => route('ins.claim_rules.store'), 'id' => '', 'check' => 'early', 'value' => 30, 'action' => 'flag', 'product_id' => '', 'is_active' => true];
@endphp
@include('partials.module-tabs', ['module' => 'ins'])
<div x-data="{ row: @js($blank), checks: @js($checks), edit(row) { this.row = { ...@js($blank), ...row }; openModal('rule'); } }">
    <x-page-head title="Claim checks" subtitle="Questions asked about every claim before somebody approves it">
        <x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('fastLimit')"><i class="ph ph-lightning"></i> Without an assessor: {{ $fastLimit > 0 ? 'up to '.\App\Support\Money::short($fastLimit) : 'off' }}</button> <button type="button" class="kade-btn kade-btn-primary" @click="edit({})"><i class="ph ph-plus"></i> Add check</button></x-slot:actions>
    </x-page-head>
    <section class="card">
        @if($rules->isEmpty())
            <x-empty icon="ph-funnel" title="No checks yet" subtitle="Start with the usual ones and change the numbers later." />
            <form method="POST" action="{{ route('ins.claim_rules.store') }}" class="pb-8 text-center">@csrf<input type="hidden" name="usual" value="1"><button type="submit" class="kade-btn kade-btn-outline">Turn on the usual checks</button></form>
        @else
        <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
            <thead><tr><th>What is asked</th><th>Limit</th><th>Product</th><th>When it is so</th><th>Status</th><th></th></tr></thead>
            <tbody>@foreach($rules as $rule)
                <tr><td class="font-medium !whitespace-normal min-w-56">{{ $checks[$rule->check]['label'] }}</td><td>{{ $rule->value === null ? '—' : $checks[$rule->check]['value'].': '.number_format($rule->value) }}</td><td>{{ $rule->product?->name ?? 'All' }}</td>
                    <td>{{ $rule->action === 'stop' ? 'Cannot be approved' : 'Approver must explain' }}</td><td><span class="badge badge-{{ $rule->is_active ? 'green' : 'gray' }}">{{ $rule->is_active ? 'On' : 'Off' }}</span></td>
                    <td class="text-right"><button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit" @click="edit(@js(['url' => route('ins.claim_rules.update', $rule), 'id' => $rule->id, 'value' => $rule->value === null ? '' : (float) $rule->value, 'product_id' => (string) $rule->product_id, 'check' => $rule->check, 'action' => $rule->action, 'is_active' => $rule->is_active]))"><i class="ph ph-pencil-simple"></i></button>
                        <form method="POST" action="{{ route('ins.claim_rules.destroy', $rule) }}" class="inline" data-confirm="Remove this check?">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn kade-icon-btn-red" aria-label="Remove"><i class="ph ph-trash"></i></button></form></td></tr>
            @endforeach</tbody>
        </table></div>
        @endif
    </section>
    <x-modal id="rule" icon="ph-funnel" title="Claim check"><form method="POST" :action="row.url" class="space-y-4">@csrf<template x-if="row.id"><input type="hidden" name="_method" value="PUT"></template>
        <x-field label="What to ask" name="c_check" required><x-form.select id="c_check" name="check" x-model="row.check" @change="row.value = checks[row.check].usual ?? ''" required>@foreach($checks as $key => $check)<option value="{{ $key }}">{{ $check['label'] }}</option>@endforeach</x-form.select></x-field>
        <div x-show="checks[row.check].value"><label class="form-label" for="c_value"><span x-text="checks[row.check].value"></span> <span class="req">*</span></label><x-form.input type="number" id="c_value" name="value" min="0" step="0.01" x-model="row.value" ::required="!! checks[row.check].value" /></div>
        <x-field label="Product" name="c_product"><x-form.select id="c_product" name="product_id" x-model="row.product_id"><option value="">All products</option>@foreach($products as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="When it is so" name="c_action" required><x-form.select id="c_action" name="action" x-model="row.action" required><option value="flag">The approver must explain in writing</option><option value="stop">The claim cannot be approved</option></x-form.select></x-field>
        <label class="flex items-center gap-2 text-sm" x-show="row.id"><input type="checkbox" name="is_active" value="1" x-model="row.is_active"> In use</label>
        @include('insurer._buttons', ['modal' => 'rule', 'label' => 'Save'])
    </form></x-modal>
    <x-modal id="fastLimit" icon="ph-lightning" title="Settle without an assessor" subtitle="Small losses are worked out from the papers alone"><form method="POST" action="{{ route('ins.claim_rules.fast') }}" class="space-y-4">@csrf @method('PUT')
        <x-field label="Largest loss (TZS)" name="limit" required hint="0 when every claim needs an assessor"><x-form.input type="number" id="limit" name="limit" min="0" step="0.01" value="{{ $fastLimit }}" required /></x-field>
        <p class="text-sm text-gray-600">Somebody else still approves each claim, and the claim checks still run.</p>
        @include('insurer._buttons', ['modal' => 'fastLimit', 'label' => 'Save'])</form></x-modal>
</div>
@endsection
