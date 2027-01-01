@extends('layouts.app')

@section('title', 'Budget - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $sum = fn ($type, $key) => collect($rows->get($type, []))->sum($key);
    $figure = fn ($amount) => $amount < 0 ? '('.number_format(abs($amount)).')' : number_format($amount);
    $profit = ['to_date' => $sum('Income', 'to_date') - $sum('Expense', 'to_date'), 'actual' => $sum('Income', 'actual') - $sum('Expense', 'actual')];
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<div x-data="{ edit: {{ $hasBudget ? 'false' : 'true' }} }">
<x-page-head title="Budget {{ $year }}" subtitle="What was planned against what the books say">
    <x-slot:actions>
        <a href="{{ route('accounting.budget', array_filter(['year' => $year - 1, 'branch' => $branch?->id])) }}" class="kade-btn kade-btn-outline"><i class="ph ph-caret-left"></i> {{ $year - 1 }}</a>
        <a href="{{ route('accounting.budget', array_filter(['year' => $year + 1, 'branch' => $branch?->id])) }}" class="kade-btn kade-btn-outline">{{ $year + 1 }} <i class="ph ph-caret-right"></i></a>
        <a href="{{ route('accounting.budget', array_filter(['year' => $year, 'branch' => $branch?->id, 'export' => 'csv'])) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
        <button type="button" class="kade-btn kade-btn-primary" x-show="! edit" @click="edit = true"><i class="ph ph-pencil-simple"></i> Change budget</button>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-trend-up" label="Income" :value="Money::short($sum('Income', 'actual'))" :hint2="'Planned to date '.Money::short($sum('Income', 'to_date'))" />
    <x-stat-card icon="ph-trend-down" label="Costs" :value="Money::short($sum('Expense', 'actual'))" :hint2="'Planned to date '.Money::short($sum('Expense', 'to_date'))" />
    <x-stat-card icon="ph-coins" :label="$profit['actual'] < 0 ? 'Loss' : 'Profit'" :value="Money::short(abs($profit['actual']))" :hint2="'Planned to date '.Money::short($profit['to_date'])" />
    <x-stat-card icon="ph-calendar" label="Of the year gone" :value="round($elapsed * 100).'%'" :hint2="'Until '.$until->format('d M Y')" />
</div>

<div class="flex flex-wrap items-center gap-2 mb-4">
    @if($branches->count() > 1)<a class="kade-chip {{ $branch ? '' : 'active' }}" href="{{ route('accounting.budget', ['year' => $year]) }}">All together</a>@foreach($branches as $item)<a class="kade-chip {{ $branch?->is($item) ? 'active' : '' }}" href="{{ route('accounting.budget', ['year' => $year, 'branch' => $item->id]) }}">{{ $item->name }}</a>@endforeach @endif
    <form method="POST" action="{{ route('accounting.budget.rule') }}" class="sm:ml-auto flex items-center gap-3 text-sm">@csrf<input type="hidden" name="stop" value="{{ $stops ? 0 : 1 }}"><span class="text-gray-600">{{ $stops ? 'A cost above its budget is refused.' : 'A cost above its budget is pointed out.' }}</span><button class="kade-btn kade-btn-outline kade-btn-sm">{{ $stops ? 'Only point it out' : 'Refuse it' }}</button></form>
</div>

<form method="POST" action="{{ route('accounting.budget.store') }}" class="card">
    @csrf <input type="hidden" name="year" value="{{ $year }}">@if($branch)<input type="hidden" name="branch" value="{{ $branch->id }}">@endif
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Account</th><th class="text-right">For the year (TZS)</th><th class="text-right">Planned to date</th><th class="text-right">Actual</th><th class="text-right">Better (worse)</th><th></th></tr></thead>
            @foreach(['Income' => 'Income', 'Expense' => 'Costs'] as $type => $heading)
                <tbody>
                    <tr><th colspan="6" class="!text-left !px-3 !py-2 bg-gray-50">{{ $heading }}</th></tr>
                    @foreach($rows->get($type, []) as $row)
                        <tr x-show="edit || {{ $row['budget'] || $row['actual'] ? 'true' : 'false' }}">
                            <td class="font-medium"><a href="{{ route('accounting.ledger', ['coa_id' => $row['account']->id, 'from' => $year.'-01-01', 'to' => $until->toDateString()]) }}">{{ $row['account']->name }}</a></td>
                            <td class="text-right tabular-nums"><span x-show="! edit">{{ number_format($row['budget']) }}</span><span x-show="edit" x-cloak class="inline-block w-40"><x-form.input type="number" name="amounts[{{ $row['account']->id }}]" min="0" step="any" value="{{ $row['budget'] ?: '' }}" class="text-right" aria-label="{{ $row['account']->name }}" /></span></td>
                            <td class="text-right tabular-nums">{{ number_format($row['to_date']) }}</td>
                            <td class="text-right tabular-nums">{{ $figure($row['actual']) }}</td>
                            <td class="text-right tabular-nums font-semibold {{ $row['budget'] && $row['better'] < 0 ? 'text-red-700' : '' }}">{{ $row['budget'] ? $figure($row['better']) : '—' }}</td>
                            <td class="text-right"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" onclick="planMonths(@js(route('accounting.budget.months', $row['account'])), @js($row['account']->name), @js($row['months'] ?? array_fill(0, 12, $row['budget'] ? round($row['budget'] / 12, 2) : '')))">{{ $row['months'] ? 'By month' : 'Plan months' }}</button></td>
                        </tr>
                    @endforeach
                    <tr class="font-semibold"><td>Total</td><td class="text-right tabular-nums">{{ number_format($sum($type, 'budget')) }}</td><td class="text-right tabular-nums">{{ number_format($sum($type, 'to_date')) }}</td><td class="text-right tabular-nums">{{ $figure($sum($type, 'actual')) }}</td><td class="text-right tabular-nums">{{ $sum($type, 'budget') ? $figure(($sum($type, 'actual') - $sum($type, 'to_date')) * ($type === 'Income' ? 1 : -1)) : '—' }}</td><td></td></tr>
                </tbody>
            @endforeach
        </table>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-t border-gray-100">
        <p class="text-sm text-gray-600">The plan is spread evenly over the year, unless its months were planned one by one. Leave an account empty when it has no budget.</p>
        <button type="submit" class="kade-btn kade-btn-primary" x-show="edit" x-cloak><i class="ph ph-floppy-disk"></i> Save budget</button>
    </div>
</form>
</div>
<x-modal id="planMonths" size="lg" icon="ph-calendar-dots" title="Budget by month"><form method="POST" action="" class="space-y-4">@csrf<input type="hidden" name="year" value="{{ $year }}">@if($branch)<input type="hidden" name="branch" value="{{ $branch->id }}">@endif
    <p class="text-sm font-medium" data-name></p>
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-4">@for($month = 1; $month <= 12; $month++)<x-field :label="\Carbon\Carbon::create($year, $month)->format('F')" :name="'month_'.$month"><x-form.input type="number" id="month_{{ $month }}" name="months[]" min="0" step="any" /></x-field>@endfor</div>
    @include('insurer._buttons', ['modal' => 'planMonths', 'label' => 'Save the months'])</form></x-modal>
@push('scripts')
<script>
    function planMonths(url, name, months) {
        const form = document.querySelector('#planMonths form');
        form.action = url;
        form.querySelector('[data-name]').textContent = name;
        form.querySelectorAll('[name="months[]"]').forEach((field, index) => field.value = months[index]);
        openModal('planMonths');
    }
</script>
@endpush
@endsection
