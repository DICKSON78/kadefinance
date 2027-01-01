@extends('layouts.app')

@section('title', 'Payroll Payheads - FedhaDesk')

@section('content')
@php
    use App\Models\PayrollPayhead;
    $blank = ['id' => '', 'code' => '', 'name' => '', 'type' => 'Earning', 'category' => '', 'default_amount' => '', 'is_percentage' => false, 'percentage_value' => '', 'percentage_of' => '', 'coa_id' => '', 'is_taxable' => true, 'is_pf_applicable' => true];
    $legal = ['stat-paye' => 'Tax', 'stat-nssf-emp' => 'Pension, employee', 'stat-emp-nssf' => 'Pension, employer', 'stat-emp-sdl' => 'Skills levy', 'stat-emp-wcf' => 'Workers compensation'];
    $row = fn (PayrollPayhead $one): array => [...array_intersect_key($one->toArray(), $blank), 'is_percentage' => (bool) $one->is_percentage, 'is_taxable' => (bool) $one->is_taxable, 'is_pf_applicable' => (bool) $one->is_pf_applicable];
    $sent = $errors->any() ? [...$blank, ...array_intersect_key(old(), $blank)] : $blank;
@endphp
@include('partials.module-tabs', ['module' => 'payroll'])

<div x-data="{ row: @js($sent), blank: @js($blank), lists: @js(PayrollPayhead::CATEGORIES), get legal() { return String(this.row.category || '').startsWith('stat-') }, open(row) { this.row = { ...this.blank, ...row }; openModal('payheadForm'); } }">
<x-page-head title="Payheads" subtitle="What is added to a salary and what is taken from it">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" @click="open({})"><i class="ph ph-plus"></i> New payhead</button></x-slot:actions>
</x-page-head>

<x-stat-cards :cards="[
    ['ph-plus-circle', 'Earnings', number_format($payheads->where('type', 'Earning')->count()), number_format($payheads->where('type', 'Earning')->where('is_taxable', false)->count()).' not taxed'],
    ['ph-minus-circle', 'Deductions', number_format($payheads->where('type', 'Deduction')->reject(fn ($one) => str_starts_with((string) $one->category, 'stat-emp-'))->count()), 'Taken from the employee'],
    ['ph-scales', 'Fixed by law', number_format($payheads->filter(fn ($one) => str_starts_with((string) $one->category, 'stat-'))->count()), 'Tax, pension and levies'],
    ['ph-toggle-left', 'Switched off', number_format($payheads->where('status', '!=', 'Active')->count()), 'Not counted in any salary'],
]" />

<section class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead><tr><th>Code</th><th data-mark="ph-list-checks">Name</th><th>Type</th><th>Category</th><th class="text-right">Amount (TZS)</th><th>Rate</th><th>Account</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($payheads as $payhead)
                <tr>
                    <td class="font-mono text-xs">{{ $payhead->code }}</td>
                    <td class="font-semibold text-gray-900">{{ $payhead->nameIn($month) }}@if($payhead->type === 'Earning' && ! $payhead->is_taxable)<span class="block text-xs font-normal text-gray-600">Not taxed</span>@endif</td>
                    <td>@if(str_starts_with((string) $payhead->category, 'stat-emp-'))<span class="badge badge-blue">Paid by the employer</span>@else<span class="badge badge-{{ $payhead->type === 'Earning' ? 'green' : 'amber' }}">{{ $payhead->type }}</span>@endif</td>
                    <td class="text-sm">{{ $legal[$payhead->category] ?? $payhead->category ?? '—' }}</td>
                    <td class="text-right tabular-nums">{{ $payhead->default_amount > 0 ? number_format($payhead->default_amount) : '—' }}</td>
                    <td class="text-sm">{{ $payhead->is_percentage ? $payhead->percentIn($month).'% of '.($payhead->percentageOf?->name ?? 'basic salary') : '—' }}</td>
                    <td class="text-sm">{{ $payhead->coa ? $payhead->coa->code.' '.$payhead->coa->name : '—' }}</td>
                    <td><span class="badge badge-{{ $payhead->status === 'Active' ? 'green' : 'gray' }}">{{ $payhead->status === 'Active' ? 'On' : 'Off' }}</span></td>
                    <td><div class="flex items-center justify-end gap-1.5">
                        <button type="button" class="kade-icon-btn kade-icon-btn-brand" title="Edit" aria-label="Edit {{ $payhead->name }}" @click="open(@js($row($payhead)))"><i class="ph ph-pencil-simple"></i></button>
                        <form method="POST" action="{{ route('payroll.payheads.toggle', $payhead) }}" data-confirm="{{ $payhead->status === 'Active' ? 'Switch off '.$payhead->name.'? Draft salaries are worked out again without it.' : 'Switch on '.$payhead->name.'?' }}">@csrf<button type="submit" class="kade-icon-btn kade-icon-btn-brand" title="{{ $payhead->status === 'Active' ? 'Switch off' : 'Switch on' }}" aria-label="{{ $payhead->status === 'Active' ? 'Switch off' : 'Switch on' }} {{ $payhead->name }}"><i class="ph ph-{{ $payhead->status === 'Active' ? 'eye-slash' : 'eye' }}"></i></button></form>
                        <x-record-actions kind="payhead" :record="$payhead" />
                    </div></td>
                </tr>
                @empty<tr><td colspan="9"><x-empty icon="ph-coins" title="No payheads yet" subtitle="A basic salary payhead with the code BASIC is needed first." /></td></tr>@endforelse
            </tbody>
        </table>
    </div>
</section>

<x-modal id="payheadForm" icon="ph-coins" title="Payhead" subtitle="Draft salaries follow the change at once" size="lg">
    <form method="POST" action="{{ route('payroll.payheads.store') }}" class="space-y-4">
        @csrf <input type="hidden" name="id" :value="row.id">
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Code" name="ph_code" required :error="$errors->first('code')"><x-form.input id="ph_code" name="code" x-model="row.code" maxlength="60" ::readonly="legal" required /></x-field>
            <x-field label="Name" name="ph_name" required><x-form.input id="ph_name" name="name" x-model="row.name" maxlength="120" required /></x-field>
            <x-field label="Type" name="ph_type" required><x-form.select id="ph_type" name="type" x-model="row.type" ::class="legal && 'pointer-events-none opacity-70'"><option value="Earning">Earning</option><option value="Deduction">Deduction</option></x-form.select></x-field>
            <x-field label="Category" name="ph_category" :error="$errors->first('category')">
                <x-form.select id="ph_category" name="category" x-model="row.category" ::class="legal && 'pointer-events-none opacity-70'">
                    <option value="">None</option>
                    <template x-for="one in [...new Set([...(lists[row.type] || []), row.category].filter(Boolean))]" :key="one"><option :value="one" :selected="one === row.category" x-text="(@js($legal))[one] || one"></option></template>
                </x-form.select></x-field>
            <x-field label="How much" name="ph_how"><x-form.select id="ph_how" ::value="row.is_percentage ? '1' : ''" @change="row.is_percentage = $event.target.value === '1'"><option value="">A fixed amount</option><option value="1">A percentage</option></x-form.select></x-field>
            <input type="hidden" name="is_percentage" :value="row.is_percentage ? 1 : 0">
            <div x-show="! row.is_percentage"><x-field label="Amount (TZS)" name="ph_amount" hint="Used when an employee has no amount of their own"><x-form.input type="number" step="0.01" min="0" id="ph_amount" name="default_amount" x-model="row.default_amount" /></x-field></div>
            <div x-show="row.is_percentage" x-cloak><x-field label="Percent" name="ph_percent"><x-form.input type="number" step="0.01" min="0" max="100" id="ph_percent" name="percentage_value" x-model="row.percentage_value" ::readonly="legal" /></x-field><p class="form-help" x-show="legal">What the law fixes changes from a month on: <a href="{{ route('payroll.rates') }}" class="underline font-medium">Tax &amp; Rates</a>.</p></div>
            <div x-show="row.is_percentage" x-cloak><x-field label="Of" name="ph_of"><x-form.select id="ph_of" name="percentage_of" x-model="row.percentage_of"><option value="">Basic salary</option>@foreach($earnings as $one)<option value="{{ $one->id }}">{{ $one->name }}</option>@endforeach</x-form.select></x-field></div>
            <x-field label="Account in the books" name="ph_coa" hint="Empty: the salary account"><x-form.select id="ph_coa" name="coa_id" x-model="row.coa_id"><option value="">The usual one</option>@foreach($coas as $coa)<option value="{{ $coa->id }}">{{ $coa->code }} {{ $coa->name }}</option>@endforeach</x-form.select></x-field>
        </div>
        <div class="flex flex-wrap gap-x-6 gap-y-2" x-show="row.type === 'Earning'">
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_taxable" value="1" x-model="row.is_taxable"> Taxed</label>
            <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_pf_applicable" value="1" x-model="row.is_pf_applicable"> Counts for NSSF</label>
        </div>
        <p class="text-sm text-gray-600" x-show="row.type === 'Earning'">An allowance is taxed unless the law leaves it out, for example money that only repays costs.</p>
        @include('insurer._buttons', ['modal' => 'payheadForm', 'label' => 'Save'])
    </form>
</x-modal>
</div>
@if($errors->hasAny(['code', 'name', 'category', 'percentage_value', 'default_amount']))<script>document.addEventListener('DOMContentLoaded', () => openModal('payheadForm'));</script>@endif
@endsection
