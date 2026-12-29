@extends('layouts.app')
@section('title', ($report->exists ? $report->name : 'New report').' - FedhaDesk')
@section('content')
@php
    $start = ['source' => old('source', $report->source), 'columns' => array_values(old('columns', $report->columns ?? [])), 'groups' => array_values(old('group_by', $report->group_by ?? [])), 'filters' => array_values(old('filters', $report->filters ?? [])), 'sort' => old('sort_by', $report->sort_by) ?? ''];
@endphp
<x-page-head :title="$report->exists ? e($report->name) : 'New report'" back="1" :backUrl="$report->exists ? route('reports.own.show', $report) : route('reports.own')" />
<form method="POST" action="{{ $report->exists ? route('reports.own.update', $report) : route('reports.own.store') }}" class="space-y-4"
    x-data="{ sources: @js($sources), tests: @js($tests), ...@js($start), next: 1000,
        get all() { return this.sources[this.source]?.columns ?? {} }, get free() { return Object.keys(this.all).filter(c => ! this.columns.includes(c)) },
        fits(column) { return Object.entries(this.tests).filter(([, test]) => test.types.includes(this.all[column]?.type)) },
        move(i, by) { const to = i + by; if (to < 0 || to >= this.columns.length) return; this.columns.splice(to, 0, this.columns.splice(i, 1)[0]) },
        change() { this.columns = Object.keys(this.all).slice(0, 5); this.groups = []; this.filters = []; this.sort = '' },
        input(filter) { if (['past', 'coming'].includes(filter.test)) return 'number'; return { number: 'number', money: 'number', date: 'date' }[this.all[filter.column]?.type] ?? 'text' } }"
    x-init="filters = filters.map(f => ({ ...f, ask: !! Number(f.ask ?? 0), key: next++ }))">@csrf @if($report->exists)@method('PUT')@endif
    <x-steps save="Save report" :drafts="! $report->exists" :filled="$report->exists">
    <section class="card p-5" data-step="Report" data-icon="ph-file-text"><h2 class="font-semibold mb-3">Report</h2><div class="grid sm:grid-cols-3 gap-4">
        <x-field label="Name" name="name" required><x-form.input id="name" name="name" value="{{ old('name', $report->name) }}" maxlength="100" required /></x-field>
        <x-field label="What it is for" name="description"><x-form.input id="description" name="description" value="{{ old('description', $report->description) }}" maxlength="255" /></x-field>
        <x-field label="About" name="source" required><select id="source" name="source" class="kade-input" x-model="source" @change="change()">@foreach($sources as $value => $source)<option value="{{ $value }}">{{ $source['name'] }}</option>@endforeach</select></x-field>
    </div><div class="mt-4"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="for_all" value="1" @checked(old('for_all', $report->for_all))> Other staff can use it too</label></div></section>
        <section class="card p-5" data-step="Columns" data-icon="ph-columns"><h2 class="font-semibold mb-3">Columns</h2>
            <ul class="space-y-2">
                <template x-for="(column, i) in columns" :key="column"><li class="flex items-center justify-between gap-2 rounded-lg border border-gray-200 pl-3 pr-1 py-1 text-sm"><input type="hidden" name="columns[]" :value="column"><span x-text="all[column]?.label ?? 'No longer there'"></span>
                    <span class="flex shrink-0"><button type="button" class="kade-icon-btn" title="Up" @click="move(i, -1)"><i class="ph ph-arrow-up"></i></button><button type="button" class="kade-icon-btn" title="Down" @click="move(i, 1)"><i class="ph ph-arrow-down"></i></button><button type="button" class="kade-icon-btn" title="Leave out" @click="columns.splice(i, 1)"><i class="ph ph-x"></i></button></span></li></template>
            </ul>
            <p class="text-sm font-medium mt-4 mb-2" x-show="free.length">Add</p><div class="flex flex-wrap gap-1.5"><template x-for="column in free" :key="column"><button type="button" class="kade-chip !px-2 !py-1 !text-xs" @click="columns.push(column)" x-text="all[column].label"></button></template></div></section>
        <div class="space-y-4" data-step="Totals and order" data-icon="ph-sort-ascending">
            <section class="card p-5"><h2 class="font-semibold">Add up by</h2><p class="text-sm text-gray-600 mb-3">One line for each, with totals of the money columns. Leave empty for a plain list.</p>
                <div class="space-y-2">
                    <template x-for="(group, i) in groups" :key="i"><div class="flex gap-2"><select name="group_by[]" x-model="groups[i]" class="kade-input" aria-label="Add up by"><template x-for="[key, column] in Object.entries(all)" :key="key"><option :value="key" x-text="column.label" :selected="key === group"></option></template></select><button type="button" class="kade-icon-btn" title="Remove" @click="groups.splice(i, 1)"><i class="ph ph-x"></i></button></div></template>
                    <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="groups.length < 3" @click="groups.push(all.branch ? 'branch' : Object.keys(all)[0])"><i class="ph ph-plus"></i> Add</button>
                </div></section>
            <section class="card p-5"><h2 class="font-semibold mb-3">Order</h2><div class="flex flex-wrap items-center gap-4"><select name="sort_by" x-model="sort" class="kade-input !w-auto" aria-label="Order by"><option value="">First column</option><template x-for="column in (groups.length ? groups : columns)" :key="column"><option :value="column" x-text="all[column]?.label" :selected="column === sort"></option></template></select><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="sort_down" value="1" @checked(old('sort_down', $report->sort_down))> Highest first</label></div></section>
        </div>
    <section class="card p-5" data-step="Only rows where" data-icon="ph-funnel"><h2 class="font-semibold mb-3">Only rows where</h2>
        <div class="space-y-3"><template x-for="(filter, i) in filters" :key="filter.key"><div class="grid sm:grid-cols-[1fr_12rem_1fr_auto_auto] gap-2 items-center">
            <select :name="`filters[${i}][column]`" x-model="filter.column" @change="if (! fits(filter.column).some(([key]) => key === filter.test)) filter.test = 'is'" class="kade-input" aria-label="Column"><template x-for="[key, column] in Object.entries(all)" :key="key"><option :value="key" x-text="column.label" :selected="key === filter.column"></option></template></select>
            <select :name="`filters[${i}][test]`" x-model="filter.test" class="kade-input" aria-label="Condition"><template x-for="[key, test] in fits(filter.column)" :key="key"><option :value="key" x-text="test.label" :selected="key === filter.test"></option></template></select>
            <div><template x-if="! ['empty', 'filled'].includes(filter.test) && all[filter.column]?.type === 'yes'"><select :name="`filters[${i}][value]`" x-model="filter.value" class="kade-input" aria-label="Value"><option value="yes">Yes</option><option value="no">No</option></select></template><template x-if="! ['empty', 'filled'].includes(filter.test) && all[filter.column]?.type !== 'yes'"><input :type="input(filter)" step="any" :name="`filters[${i}][value]`" x-model="filter.value" class="kade-input" aria-label="Value"></template></div>
            <label class="flex items-center gap-2 text-sm whitespace-nowrap"><input type="checkbox" :name="`filters[${i}][ask]`" value="1" x-model="filter.ask"> Ask each time</label><button type="button" class="kade-icon-btn" title="Remove" @click="filters.splice(i, 1)"><i class="ph ph-x"></i></button>
        </div></template>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" @click="filters.push({ column: Object.keys(all)[0], test: 'is', value: '', ask: false, key: next++ })"><i class="ph ph-plus"></i> Add condition</button></div></section>
    </x-steps>
</form>
@endsection
