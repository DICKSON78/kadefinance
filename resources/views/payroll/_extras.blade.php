@php($hourly = array_keys(array_filter(\App\Models\PayrollExtra::KINDS, fn ($rule) => isset($rule['times']))))
<section class="card mb-6 min-w-0" id="extras">
    <div class="card-header">
        <div><h2 class="font-semibold">Overtime, bonuses and one-off amounts</h2><p class="text-sm text-gray-600">Counted in {{ $month }} only</p></div>
        <button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('addExtra')"><i class="ph ph-plus"></i> Add</button>
    </div>
    <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Employee</th><th>What</th><th class="text-right">Hours</th><th class="text-right">Amount</th><th>Note</th><th></th></tr></thead>
        <tbody>@forelse($extras as $extra)
            <tr><td><x-person :of="$extra->employee" /></td><td>{{ $extra->kind }}</td><td class="text-right tabular-nums">{{ $extra->hours }}</td>
                <td class="text-right tabular-nums font-semibold">{{ $extra->rule()['type'] === 'Deduction' ? '-' : '' }}{{ number_format($extra->amount) }}</td><td class="!whitespace-normal">{{ $extra->note }}</td>
                <td><div class="flex justify-end gap-1.5"><x-record-actions kind="payroll-extra" :record="$extra" /></div></td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-clock-countdown" title="Nothing extra this month" subtitle="Add overtime hours, a bonus or a deduction before you approve the salaries." /></td></tr>@endforelse</tbody>
    </table></div>
</section>

<x-modal id="addExtra" icon="ph-clock-countdown" title="Add to {{ $month }}">
    <form method="POST" action="{{ route('payroll.extras.store') }}" class="space-y-4" x-data="{ kind: @js(old('kind', 'Overtime')), hourly: @js($hourly), takes: @js(array_values(array_filter(array_keys(\App\Models\PayrollExtra::KINDS), \App\Models\PayrollExtra::takes(...)))), get cause() { return this.takes.includes(this.kind) }, get byHour() { return this.hourly.includes(this.kind) } }">
        @csrf <input type="hidden" name="payroll_month" value="{{ $month }}">
        <x-field label="What" name="kind" required><x-form.select id="kind" name="kind" x-model="kind" required>@foreach(\App\Models\PayrollExtra::KINDS as $kind => $rule)<option>{{ $kind }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Employee" name="employee_id"><x-form.select id="employee_id" name="employee_id" ::required="byHour"><option value="" x-text="byHour ? 'Choose' : 'Everyone'">Choose</option>@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected(old('employee_id') == $employee->id)>{{ $employee->full_name }}</option>@endforeach</x-form.select></x-field>
        <div x-show="byHour"><x-field label="Hours in the month" name="hours" required hint="The amount is worked out from the basic salary: overtime 1.5 times, rest days and holidays twice, night work 5% on top."><x-form.input type="number" step="0.25" min="0.25" id="hours" name="hours" value="{{ old('hours') }}" ::disabled="! byHour" ::required="byHour" /></x-field></div>
        <div x-show="! byHour" x-cloak><x-field label="Amount for each person (TZS)" name="amount" required><x-form.input type="number" step="0.01" min="1" id="amount" name="amount" value="{{ old('amount') }}" ::disabled="byHour" ::required="! byHour" /></x-field></div>
        <div><label class="form-label" for="note"><span x-text="cause ? 'Cause' : 'Note'">Note</span> <span class="req" x-show="cause">*</span></label><x-form.input id="note" name="note" maxlength="255" value="{{ old('note') }}" ::required="cause" />
            <p class="form-help" x-show="cause" x-cloak>The employee must be given the cause in writing first. For a loss, at most one quarter of the pay may be taken in a month.</p></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('addExtra')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Add</button></div>
    </form>
</x-modal>
@if($errors->hasAny(['kind', 'employee_id', 'hours', 'amount', 'note']))<script>document.addEventListener('DOMContentLoaded', () => openModal('addExtra'));</script>@endif
