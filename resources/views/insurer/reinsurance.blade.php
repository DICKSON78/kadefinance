@extends('layouts.app')

@section('title', 'Reinsurance - FedhaDesk')

@section('content')
@php
    use App\Models\Insurance\Product;
    use App\Services\Insurance\Rating;
    use App\Support\Money;
    $blank = ['url' => route('ins.reinsurers.store'), 'id' => '', 'name' => '', 'country' => '', 'rating' => '', 'contact_person' => '', 'phone' => '', 'email' => '', 'is_active' => true];
    $active = $accounts->pluck('reinsurer')->where('is_active', true);
@endphp
@include('partials.module-tabs', ['module' => 'ins'])
<div x-data="{ row: @js($blank), account: {}, kind: 'Quota share', type: 'Paid to reinsurer', members: [{ id: '', share: 100 }], edit(row) { this.row = { ...@js($blank), ...row }; openModal('reinsurer'); }, settle(row) { this.account = row; this.type = row.payable > 0 ? 'Paid to reinsurer' : 'Received from reinsurer'; openModal('settle'); } }">
    <x-page-head title="Reinsurance" subtitle="Risk shared with other insurers, and the money between you">
        <x-slot:actions>@can('ins.setup')<button type="button" class="kade-btn kade-btn-outline" @click="edit({})"><i class="ph ph-plus"></i> Reinsurer</button>@if($active->isNotEmpty())<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('treaty')"><i class="ph ph-plus"></i> Treaty</button>@endif @endcan</x-slot:actions>
    </x-page-head>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
        <x-stat-card icon="ph-share-network" label="Premium shared" :value="Money::short($accounts->sum('premium'))" :hint2="Money::short($accounts->sum('commission')).' commission'" />
        <x-stat-card icon="ph-hand-deposit" label="You owe them" :value="Money::short($accounts->sum('payable'))" hint2="To pay to reinsurers" />
        <x-stat-card icon="ph-hand-coins" label="They owe you" :value="Money::short($accounts->sum('receivable'))" hint2="On claims already paid" />
        <x-stat-card icon="ph-vault" label="Their part of open claims" :value="Money::short($accounts->sum('outstanding'))" hint2="What they will pay back" />
    </div>
    <div class="flex flex-wrap gap-2 mb-4 no-print">@foreach(['accounts' => 'Reinsurers', 'treaties' => 'Treaties', 'payments' => 'Payments'] as $key => $label)<a href="{{ route('ins.reinsurance', ['tab' => $key]) }}" class="kade-chip {{ $tab === $key ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>

    @if($tab === 'accounts')
        <section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
            <thead><tr><th>Reinsurer</th><th class="text-right">Premium</th><th class="text-right">Commission</th><th class="text-right">You owe</th><th class="text-right">Owes you</th><th class="text-right">Open claims</th><th></th></tr></thead>
            <tbody>@forelse($accounts as $row)
                @php $one = $row['reinsurer']; @endphp
                <tr><td><span class="font-medium">{{ $one->name }}</span><span class="block text-xs text-gray-600">{{ implode(', ', array_filter([$one->country, $one->rating ? 'rated '.$one->rating : null, $one->is_active ? null : 'stopped'])) }}</span></td><td class="text-right tabular-nums">{{ number_format($row['premium']) }}</td><td class="text-right tabular-nums">{{ number_format($row['commission']) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['payable']) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row['receivable']) }}</td><td class="text-right tabular-nums">{{ number_format($row['outstanding']) }}</td>
                <td><div class="flex justify-end gap-1.5">
                    @if($row['payable'] > 0 || $row['receivable'] > 0)<button type="button" class="kade-btn kade-btn-primary kade-btn-xs" @click="settle(@js(['id' => $one->id, 'name' => $one->name, 'payable' => $row['payable'], 'receivable' => $row['receivable']]))">Settle</button>@endif
                    <a href="{{ route('ins.reinsurers.bordereau', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs" title="Premium and claims shared this year"><i class="ph ph-download-simple"></i> Bordereau</a>
                    @can('ins.setup')<button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit {{ $one->name }}" @click="edit(@js(['url' => route('ins.reinsurers.update', $one), 'id' => $one->id, 'is_active' => $one->is_active] + array_map('strval', $one->only(['name', 'country', 'rating', 'contact_person', 'phone', 'email']))))"><i class="ph ph-pencil-simple"></i></button> <x-record-actions kind="ins-reinsurer" :record="$one" />@endcan
                </div></td></tr>
            @empty<tr><td colspan="7"><x-empty icon="ph-share-network" title="No reinsurers yet" subtitle="Without them the company keeps every risk." /></td></tr>@endforelse</tbody>
        </table></div></section>
    @elseif($tab === 'treaties')
        <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-4">@forelse($treaties as $treaty)
            <section class="card p-5">
                <div class="flex items-start justify-between gap-3"><div class="min-w-0"><h2 class="font-semibold">{{ $treaty->name }}</h2><p class="text-sm text-gray-600">{{ $treaty->kind }}, {{ $treaty->class ?? 'all classes' }}</p></div><span class="badge {{ $treaty->ends_on->lt(today()) ? 'badge-gray' : ($treaty->starts_on->gt(today()) ? 'badge-blue' : 'badge-green') }}">{{ $treaty->ends_on->lt(today()) ? 'Ended' : ($treaty->starts_on->gt(today()) ? 'Not started' : 'Running') }}</span></div>
                <dl class="space-y-2 text-sm mt-4">
                    @foreach($treaty->kind === 'Quota share' ? ['They take' => Rating::percent($treaty->ceded_rate).' of every policy', 'Commission' => Rating::percent($treaty->commission_rate)] : ['You keep up to' => 'TZS '.number_format($treaty->retention).($treaty->kind === 'Surplus' ? ' a policy' : ' a claim'), 'They take the next' => 'TZS '.number_format($treaty->capacity)] + ($treaty->kind === 'Surplus' ? ['Commission' => Rating::percent($treaty->commission_rate)] : ['Price' => 'TZS '.number_format($treaty->premium)]) as $label => $value)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $label }}</dt><dd class="text-right font-medium">{{ $value }}</dd></div>@endforeach
                    <div class="flex justify-between gap-3"><dt class="text-gray-600">From</dt><dd class="text-right">{{ $treaty->starts_on->format('d M Y') }} to {{ $treaty->ends_on->format('d M Y') }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-gray-600">Premium shared</dt><dd class="font-medium tabular-nums">{{ number_format((float) $treaty->cessions_sum_premium) }}</dd></div>
                </dl>
                <ul class="text-sm mt-4 pt-3 border-t border-gray-100 space-y-1">@foreach($treaty->shares as $share)<li class="flex justify-between gap-3"><span>{{ $share->reinsurer->name }}</span><span class="tabular-nums">{{ Rating::percent($share->share) }}</span></li>@endforeach</ul>
                <div class="flex items-center gap-1.5 mt-4"><x-record-actions kind="ins-treaty" :record="$treaty" />
                @if($treaty->cessions_count === 0)@can('ins.setup')<form method="POST" action="{{ route('ins.treaties.destroy', $treaty) }}"  data-confirm="Delete {{ $treaty->name }}? Nothing was shared under it yet.">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Delete</button></form>@endcan @endif</div>
            </section>
        @empty<section class="card md:col-span-2 xl:col-span-3"><x-empty icon="ph-handshake" title="No treaties yet" subtitle="Add a reinsurer first, then the treaty you signed." /></section>@endforelse</div>
    @else
        <section class="card"><x-list-tools :rows="$payments" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
            <thead><tr><th>Number</th><th>Reinsurer</th><th>What</th><th>Date</th><th class="text-right">Amount</th></tr></thead>
            <tbody>@forelse($payments as $row)<tr><td>{{ $row->settlement_no }}<span class="block text-xs text-gray-600">{{ $row->reference }}</span></td><td>{{ $row->reinsurer->name }}</td><td>{{ $row->type }}<span class="block text-xs text-gray-600">{{ str_replace('_', ' ', (string) $row->method) }}</span></td><td>{{ $row->settled_on->format('d M Y') }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->amount) }}</td></tr>@empty<tr><td colspan="5"><x-empty icon="ph-receipt" title="No payments yet" /></td></tr>@endforelse</tbody>
        </table></div>@if($payments->hasPages())<div class="p-4">{{ $payments->links() }}</div>@endif</section>
    @endif

    <x-modal id="settle" icon="ph-handshake" title="Settle with reinsurer"><form method="POST" action="{{ route('ins.reinsurance.settle') }}" class="space-y-4">@csrf<input type="hidden" name="reinsurer_id" :value="account.id">
        <p class="text-sm"><strong x-text="account.name"></strong>: you owe TZS <span x-text="Number(account.payable ?? 0).toLocaleString()"></span>, and it owes you TZS <span x-text="Number(account.receivable ?? 0).toLocaleString()"></span>.</p>
        <x-field label="What happened" name="t_type" required><x-form.select id="t_type" name="type" x-model="type" required><option value="Paid to reinsurer">We paid them</option><option value="Received from reinsurer">They paid us</option><option value="Set off">Their claims were taken off what we owe</option></x-form.select></x-field>
        @include('insurer._money_fields', ['id' => 'set', 'date' => 'settled_on'])
        @include('insurer._buttons', ['modal' => 'settle', 'label' => 'Save'])
    </form></x-modal>
    @can('ins.setup')
        <x-modal id="reinsurer" icon="ph-buildings" title="Reinsurer"><form method="POST" :action="row.url" class="space-y-4">@csrf<template x-if="row.id"><input type="hidden" name="_method" value="PUT"></template>
            <div class="grid sm:grid-cols-2 gap-4">@foreach(['name' => 'Name', 'country' => 'Country', 'rating' => 'Credit rating', 'contact_person' => 'Contact person', 'phone' => 'Phone', 'email' => 'Email'] as $field => $label)<x-field :label="$label" :name="'n_'.$field" :required="$field === 'name'"><x-form.input :type="$field === 'email' ? 'email' : 'text'" :id="'n_'.$field" :name="$field" x-model="row.{{ $field }}" :required="$field === 'name'" /></x-field>@endforeach</div>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" :checked="row.is_active"> Still working together</label>
            @include('insurer._buttons', ['modal' => 'reinsurer', 'label' => 'Save'])
        </form></x-modal>
        <x-modal id="treaty" icon="ph-handshake" title="New treaty" subtitle="Applies to policies issued after you save it" size="lg"><form method="POST" action="{{ route('ins.treaties.store') }}" class="space-y-4">@csrf
            <div class="grid sm:grid-cols-2 gap-4">
                <x-field label="Name" name="y_name" required><x-form.input id="y_name" name="name" placeholder="Fire surplus {{ today()->year }}" required /></x-field>
                <x-field label="Kind" name="y_kind" required><x-form.select id="y_kind" name="kind" x-model="kind" required><option value="Quota share">Quota share: a fixed part of every policy</option><option value="Surplus">Surplus: what is above your limit on a policy</option><option value="Excess of loss">Excess of loss: what is above your limit on a claim</option></x-form.select></x-field>
                <x-field label="Class of business" name="y_class"><x-form.select id="y_class" name="class"><option value="">All classes</option>@foreach(Product::CLASSES as $class => $icon)<option>{{ $class }}</option>@endforeach</x-form.select></x-field>
                <x-field label="Starts" name="y_from" required><x-form.input type="date" id="y_from" name="starts_on" value="{{ today()->startOfYear()->toDateString() }}" required /></x-field>
                <x-field label="Ends" name="y_to" required><x-form.input type="date" id="y_to" name="ends_on" value="{{ today()->endOfYear()->toDateString() }}" required /></x-field>
                <div x-show="kind === 'Quota share'"><x-field label="Part they take (%)" name="y_rate" required><x-form.input type="number" id="y_rate" name="ceded_rate" min="0.01" max="100" step="0.0001" ::disabled="kind !== 'Quota share'" ::required="kind === 'Quota share'" /></x-field></div>
                <div x-show="kind !== 'Quota share'"><x-field label="You keep up to (TZS)" name="y_keep" required><x-form.input type="number" id="y_keep" name="retention" min="1" step="0.01" ::disabled="kind === 'Quota share'" ::required="kind !== 'Quota share'" /></x-field></div>
                <div x-show="kind !== 'Quota share'"><x-field label="They take the next (TZS)" name="y_capacity" required><x-form.input type="number" id="y_capacity" name="capacity" min="1" step="0.01" ::disabled="kind === 'Quota share'" ::required="kind !== 'Quota share'" /></x-field></div>
                <div x-show="kind !== 'Excess of loss'"><x-field label="Commission they give (%)" name="y_commission"><x-form.input type="number" id="y_commission" name="commission_rate" min="0" max="100" step="0.0001" ::disabled="kind === 'Excess of loss'" /></x-field></div>
                <div x-show="kind === 'Excess of loss'"><x-field label="Price of the treaty (TZS)" name="y_premium" required><x-form.input type="number" id="y_premium" name="premium" min="0" step="0.01" ::disabled="kind !== 'Excess of loss'" ::required="kind === 'Excess of loss'" /></x-field></div>
            </div>
            <fieldset class="pt-4 border-t border-gray-100"><div class="flex items-center justify-between gap-3 mb-3"><legend class="font-semibold text-sm">Reinsurers in this treaty</legend><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="members.push({ id: '', share: '' })"><i class="ph ph-plus"></i> Add</button></div>
                <template x-for="(member, index) in members" :key="index"><div class="grid grid-cols-[1fr_7rem_auto] gap-3 mb-3 items-end">
                    <label class="block"><span class="form-label">Reinsurer</span><x-form.select ::name="`members[${index}][reinsurer_id]`" x-model="member.id" required><option value="">Choose</option>@foreach($active as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach</x-form.select></label>
                    <label class="block"><span class="form-label">Share (%)</span><x-form.input type="number" ::name="`members[${index}][share]`" x-model="member.share" min="0.01" max="100" step="0.01" required /></label>
                    <button type="button" class="kade-icon-btn kade-icon-btn-red mb-0.5" aria-label="Remove" x-show="members.length > 1" @click="members.splice(index, 1)"><i class="ph ph-trash"></i></button>
                </div></template>
            </fieldset>
            @include('insurer._buttons', ['modal' => 'treaty', 'label' => 'Save treaty'])
        </form></x-modal>
    @endcan
</div>
@endsection
