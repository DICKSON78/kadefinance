@extends('layouts.app')

@section('title', 'Loan Loss Provisions - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $date = $preview['as_of_date'] ?? today()->toDateString();
    $tabs = ['run' => ['Calculate', 'ph-calculator'], 'rules' => ['Rules', 'ph-sliders-horizontal'], 'history' => ['History', 'ph-clock-counter-clockwise']];
    $open = request()->hasAny(['date', 'page']) ? 'history' : 'run';
    $blank = ['id' => '', 'name' => '', 'min_par_days' => '0', 'max_par_days' => '', 'provision_percentage' => '', 'description' => '', 'is_active' => '1'];
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head title="Loan Loss Provisions" subtitle="Money set aside for loans that may not be paid back" />

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-shield-check" label="Set aside in the books" :value="Money::short($held)" hint2="Balance of the provision account" />
    <x-stat-card icon="ph-calendar-check" label="Last posted" :value="$dates->first() ? \Carbon\Carbon::parse($dates->first())->format('d M Y') : 'Never'" />
    <x-stat-card icon="ph-calculator" label="Needed now" :value="$preview ? Money::short($preview['total_provision']) : '—'" :hint2="$preview ? 'For '.number_format($preview['loan_count']).' loans' : 'Calculate to see it'" />
    <x-stat-card icon="ph-sliders-horizontal" label="Rules in use" :value="number_format($activeRules->count())" />
</div>

<div x-data="{
        tab: @js(array_keys($tabs)).includes(location.hash.slice(1)) ? location.hash.slice(1) : '{{ $open }}',
        rule: @js($blank),
        show(name) { this.tab = name; history.replaceState(null, '', '#' + name); },
        edit(rule) { this.rule = { ...@js($blank), ...rule }; openModal('ruleModal'); },
    }">
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1" role="tablist">
        @foreach($tabs as $key => [$label, $icon])
            <button type="button" role="tab" class="kade-chip shrink-0 !px-4 !py-2 !text-sm" :class="tab === '{{ $key }}' && 'active'" @click="show('{{ $key }}')"><i class="ph {{ $icon }}"></i> {{ $label }}</button>
        @endforeach
    </div>

    <section class="card" x-show="tab === 'run'">
        <form method="POST" action="{{ route('accounting.provisions.calculate') }}" class="flex flex-wrap items-end gap-3 p-5">
            @csrf
            <div class="w-48"><label class="form-label" for="as_of_date">Loans as at</label><x-form.input type="date" id="as_of_date" name="as_of_date" max="{{ today()->toDateString() }}" value="{{ $date }}" /></div>
            <button type="submit" class="kade-btn {{ $preview ? 'kade-btn-outline' : 'kade-btn-primary' }}"><i class="ph ph-calculator"></i> Calculate</button>
            @if($preview)
                <button type="submit" formaction="{{ route('accounting.provisions.post') }}" class="kade-btn kade-btn-primary"><i class="ph ph-check"></i> Post to the books</button>
            @endif
        </form>
        @if($preview)
            <div class="overflow-x-auto [&_td]:whitespace-nowrap border-t border-[#EDF0F9]">
                <table class="kade-table">
                    <thead><tr><th>Loan</th><th>Borrower</th><th>Rule</th><th class="text-right">Principal unpaid</th><th class="text-right">Rate</th><th class="text-right">To set aside</th></tr></thead>
                    <tbody>
                        @foreach($preview['provisions'] as $row)
                            @php $loan = $previewLoans->get($row['loan_id']); $rule = $rules->firstWhere('id', $row['provisioning_rule_id']); @endphp
                            <tr>
                                <td>@if($loan)<a href="{{ route('loans.show', $loan) }}" class="font-medium text-[#4E5186] hover:underline">{{ $loan->loan_no }}</a>@endif</td>
                                <td>{{ $loan?->client?->full_name }}</td>
                                <td>{{ $rule?->name }}</td>
                                <td class="text-right tabular-nums">{{ number_format($row['outstanding_principal']) }}</td>
                                <td class="text-right tabular-nums">{{ (float) $rule?->provision_percentage }}%</td>
                                <td class="text-right tabular-nums font-semibold">{{ number_format($row['provision_amount']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="bg-[#EDF0F9] font-semibold text-sm"><td class="px-4 py-3" colspan="5">Total</td><td class="px-4 py-3 text-right tabular-nums">{{ number_format($preview['total_provision']) }}</td></tr></tfoot>
                </table>
            </div>
        @else
            <p class="px-5 pb-5 text-sm text-gray-600">Calculate first to see the amount for each loan. Only the change since the last posting goes to the books.</p>
        @endif
    </section>

    <section class="card" x-show="tab === 'rules'" x-cloak>
        <div class="card-header"><h2 class="font-semibold">Rules by days late</h2><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" @click="edit({})"><i class="ph ph-plus"></i> Add rule</button></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Rule</th><th>Days late</th><th class="text-right">Set aside</th><th>Description</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse($rules as $rule)
                        <tr>
                            <td class="font-medium">{{ $rule->name }}</td>
                            <td>{{ $rule->max_par_days === null ? 'More than '.max(0, $rule->min_par_days - 1) : $rule->min_par_days.' to '.$rule->max_par_days }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ (float) $rule->provision_percentage }}%</td>
                            <td class="!whitespace-normal min-w-52">{{ $rule->description }}</td>
                            <td><span class="badge badge-{{ $rule->is_active ? 'green' : 'gray' }}">{{ $rule->is_active ? 'In use' : 'Off' }}</span></td>
                            <td class="text-right"><button type="button" class="kade-icon-btn kade-icon-btn-brand" aria-label="Edit {{ $rule->name }}" @click="edit(@js(array_map(fn ($value) => is_bool($value) ? (string) (int) $value : (string) $value, $rule->only(array_keys($blank)))))"><i class="ph ph-pencil-simple"></i></button></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="ph-shield-check" title="No rules yet" subtitle="Add the rates your regulator asks for." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" x-show="tab === 'history'" x-cloak>
        <div class="card-header">
            <h2 class="font-semibold">Posted provisions</h2>
            <form method="GET" action="{{ route('accounting.provisions') }}" class="w-48">
                <x-form.select name="date" onchange="this.form.submit()" aria-label="Date"><option value="">All dates</option>@foreach($dates as $posted)@php $posted = \Carbon\Carbon::parse($posted); @endphp<option value="{{ $posted->toDateString() }}" @selected(request('date') === $posted->toDateString())>{{ $posted->format('d M Y') }}</option>@endforeach</x-form.select>
            </form>
        </div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap">
            <table class="kade-table">
                <thead><tr><th>Date</th><th>Loan</th><th>Borrower</th><th>Rule</th><th class="text-right">Principal unpaid</th><th class="text-right">Set aside</th></tr></thead>
                <tbody>
                    @forelse($history as $row)
                        <tr>
                            <td>{{ $row->provision_date?->format('d M Y') }}</td>
                            <td>@if($row->loan)<a href="{{ route('loans.show', $row->loan) }}" class="font-medium text-[#4E5186] hover:underline">{{ $row->loan->loan_no }}</a>@endif</td>
                            <td>{{ $row->loan?->client?->full_name }}</td>
                            <td>{{ $row->rule?->name }}</td>
                            <td class="text-right tabular-nums">{{ number_format($row->outstanding_principal) }}</td>
                            <td class="text-right tabular-nums font-semibold">{{ number_format($row->provision_amount) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><x-empty icon="ph-clock-counter-clockwise" title="Nothing posted yet" subtitle="Calculate the provision and post it." /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($history->hasPages())<div class="px-5 py-4">{{ $history->links() }}</div>@endif
    </section>

    <x-modal id="ruleModal" icon="ph-sliders-horizontal" title="Provision rule">
        <form method="POST" action="{{ route('accounting.provisions.rules_store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="id" :value="rule.id">
            <div><label class="form-label" for="rule_name">Name <span class="req">*</span></label><x-form.input id="rule_name" name="name" x-model="rule.name" required placeholder="Substandard" /></div>
            <div class="grid grid-cols-3 gap-4">
                <div><label class="form-label" for="rule_min">From day <span class="req">*</span></label><x-form.input type="number" id="rule_min" name="min_par_days" min="0" x-model="rule.min_par_days" required /></div>
                <div><label class="form-label" for="rule_max">To day</label><x-form.input type="number" id="rule_max" name="max_par_days" min="0" x-model="rule.max_par_days" placeholder="No end" /></div>
                <div><label class="form-label" for="rule_rate">Rate % <span class="req">*</span></label><x-form.input type="number" id="rule_rate" name="provision_percentage" step="0.01" min="0" max="100" x-model="rule.provision_percentage" required /></div>
            </div>
            <div><label class="form-label" for="rule_description">Description</label><x-form.textarea id="rule_description" name="description" rows="2" x-model="rule.description"></x-form.textarea></div>
            <div><label class="form-label" for="rule_active">In use?</label><x-form.select id="rule_active" name="is_active" x-model="rule.is_active"><option value="1">Yes</option><option value="0">No</option></x-form.select></div>
            <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('ruleModal')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save rule</button></div>
        </form>
    </x-modal>
</div>
@endsection
