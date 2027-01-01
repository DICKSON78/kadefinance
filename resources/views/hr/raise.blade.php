@extends('layouts.app')

@section('title', 'Raise Pay - FedhaDesk')

@section('content')
@php
    use App\Http\Controllers\Hr\RaiseController;
    $good = $rows->where('problem', null);
    $more = $good->sum(fn ($row) => $row['new'] - $row['old']);
@endphp
@include('partials.module-tabs', ['module' => 'hr'])
<x-page-head title="Raise Pay" subtitle="A new basic salary for many people at once">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('raiseHow')"><i class="ph ph-trend-up"></i> {{ $isReady ? 'Change it' : 'Work out a raise' }}</button></x-slot:actions>
</x-page-head>
<x-stat-cards :cards="[
    ['ph-users-three', 'Employees', number_format($active->count()), 'Working here now'],
    ['ph-money', 'Basic pay now', 'TZS '.number_format($active->sum('basic_salary')), 'Of all, each month'],
    ['ph-trend-up', 'Get more', number_format($good->count()), $isReady ? 'Of '.$rows->count().' looked at' : 'Nothing worked out yet'],
    ['ph-plus-circle', 'More each month', 'TZS '.number_format($more), $good->isNotEmpty() ? \App\Support\Money::share($more, $good->sum('old'), 'on top of their pay') : 'Nothing worked out yet'],
]" />

@if($isReady)
<form method="POST" action="{{ route('hr.raise.store') }}" x-data="{ taken: {{ $good->count() }}, count() { this.taken = this.$root.querySelectorAll('[name=\'employees[]\']:checked').length } }" @change="count()" data-confirm="Give the new salaries to the people you chose, from {{ \Carbon\Carbon::parse($data['from'])->format('d M Y') }}?">
    @csrf
    @foreach(['how', 'value', 'round', 'from', 'department', 'branch_id'] as $field)@isset($data[$field])<input type="hidden" name="{{ $field }}" value="{{ $data[$field] }}">@endisset @endforeach
    <section class="card">
        <div class="card-header"><div><h2 class="font-semibold">{{ RaiseController::HOW[$data['how']] }}@isset($data['value']), {{ $data['how'] === 'percent' ? (float) $data['value'].'%' : ($data['how'] === 'amount' ? 'TZS '.number_format($data['value']) : '') }}@endisset</h2><p class="text-sm text-gray-600">From {{ \Carbon\Carbon::parse($data['from'])->format('d M Y') }}. <span x-text="taken">{{ $good->count() }}</span> of {{ $good->count() }} chosen</p></div></div>
        <div class="overflow-x-auto"><table class="kade-table">
            <thead><tr><th class="w-10" data-mark="none"><span class="sr-only">Take</span></th><th>Employee</th><th>Department</th><th class="text-right">Now</th><th class="text-right">New</th><th class="text-right">More</th></tr></thead>
            <tbody>@forelse($rows as $row)
                <tr><td>@if($row['problem'] === null)<input type="checkbox" name="employees[]" value="{{ $row['employee']->id }}" checked aria-label="Raise {{ $row['employee']->full_name }}">@endif</td><td><x-person :of="$row['employee']" :sub="$row['employee']->designation" /></td><td>{{ $row['employee']->department }}</td>
                    <td class="text-right tabular-nums">{{ number_format($row['old']) }}</td>
                    @if($row['problem'] === null)<td class="text-right tabular-nums font-semibold">{{ number_format($row['new']) }}@if($row['least'] !== null && $row['new'] < $row['least'])<small class="block font-normal text-[#C8432B]">Below the lowest pay, {{ number_format($row['least']) }}</small>@endif</td><td class="text-right tabular-nums text-[#1B7F52]">+{{ number_format($row['new'] - $row['old']) }}</td>
                    @else<td colspan="2" class="text-right text-sm text-gray-600 !whitespace-normal">{{ $row['problem'] }}</td>@endif</tr>
            @empty<tr><td colspan="6"><x-empty icon="ph-users-three" title="Nobody here" subtitle="Choose another department or branch." /></td></tr>@endforelse</tbody>
        </table></div>
        @if($good->isNotEmpty())<div class="px-5 py-4 flex flex-wrap items-end gap-3 border-t border-gray-100">
            <div class="grow min-w-60"><x-field label="Reason" name="reason" required><x-form.input id="reason" name="reason" maxlength="255" value="{{ old('reason') }}" placeholder="Yearly raise" required /></x-field></div>
            <button type="submit" class="kade-btn kade-btn-primary" :disabled="taken === 0"><i class="ph ph-check"></i> Give the new salaries</button></div>@endif
    </section>
</form>
@else
<section class="card"><x-empty icon="ph-trend-up" title="Nothing worked out yet" subtitle="Choose how much and for whom. You see every person before anything is saved." /></section>
@endif

<x-modal id="raiseHow" icon="ph-trend-up" title="Work out a raise" subtitle="You see every person before anything is saved">
    <form data-manual method="GET" action="{{ route('hr.raise') }}" class="space-y-4" x-data="{ how: @js($data['how']) }">
        <x-field label="How" name="how" required><x-form.select id="how" name="how" x-model="how">@foreach(RaiseController::HOW as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</x-form.select></x-field>
        <div class="grid sm:grid-cols-2 gap-4">
            <div x-show="how !== 'lowest'"><label class="form-label" for="value"><span x-text="how === 'percent' ? 'Percent' : 'Amount for each (TZS)'">Percent</span> <span class="req">*</span></label><x-form.input type="number" id="value" name="value" min="0.01" step="0.01" value="{{ $data['value'] ?? '' }}" ::max="how === 'percent' ? 100 : 100000000" ::disabled="how === 'lowest'" ::required="how !== 'lowest'" /></div>
            <x-field label="Rounded up to (TZS)" name="round"><x-form.select id="round" name="round">@foreach([1, 100, 1000, 5000, 10000] as $round)<option value="{{ $round }}" @selected((int) $data['round'] === $round)>{{ number_format($round) }}</option>@endforeach</x-form.select></x-field>
            <x-field label="From" name="from" required hint="A day that has passed: what was missed is added to the next salary"><x-form.input type="date" id="from" name="from" value="{{ $data['from'] }}" required /></x-field>
            <x-field label="Department" name="department"><x-form.select id="department" name="department"><option value="">All</option>@foreach($departments as $department)<option @selected(($data['department'] ?? '') === $department)>{{ $department }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Branch" name="branch_id"><x-form.select id="branch_id" name="branch_id"><option value="">All</option>@foreach($branches as $branch)<option value="{{ $branch->id }}" @selected(($data['branch_id'] ?? '') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
        </div>
        @include('insurer._buttons', ['modal' => 'raiseHow', 'label' => 'Show the people'])
    </form>
</x-modal>
@endsection
