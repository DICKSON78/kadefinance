@extends('layouts.app')
@section('title', $report->name.' - FedhaDesk')
@section('content')
@php
    $asks = collect($report->filters)->filter(fn ($filter) => ($filter['ask'] ?? false) && isset($source['columns'][$filter['column']]));
    $groups = count(array_filter($report->group_by ?? [], fn ($column) => isset($source['columns'][$column])));
    $bar = $groups === 1 ? collect($result['columns'])->search(fn ($column) => $column['type'] === 'money') : false;
@endphp
<x-page-head :title="e($report->name)" :subtitle="e($report->description ?: $source['name'])" back="1" :backUrl="route('reports.own')"><x-slot:actions>
    @if($mine)@can('reports.build')<form method="POST" action="{{ route('reports.own.destroy', $report) }}" data-confirm="Remove this report?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline"><i class="ph ph-trash"></i> Remove</button></form><a href="{{ route('reports.own.edit', $report) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Edit</a>@endcan @endif
    <a href="{{ route('reports.own.show', ['report' => $report, 'export' => 'csv', 'ask' => array_filter($answers)]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-download-simple"></i> Download</a>
</x-slot:actions></x-page-head>
@if($asks->isNotEmpty())<form method="GET" class="card p-4 mb-4 flex flex-wrap items-end gap-3 no-print">
    @foreach($asks as $i => $filter)@php [$label, , $type] = $source['columns'][$filter['column']]; $value = $answers[$i] ?? $filter['value'] ?? ''; @endphp
        <div><label class="form-label" for="ask{{ $i }}">{{ $label }} {{ \App\Services\OwnReports::TESTS[$filter['test']][0] }}</label>
            @if($type === 'yes')<select id="ask{{ $i }}" name="ask[{{ $i }}]" class="kade-input"><option value="yes" @selected($value === 'yes')>Yes</option><option value="no" @selected($value === 'no')>No</option></select>
            @else<input id="ask{{ $i }}" name="ask[{{ $i }}]" type="{{ in_array($filter['test'], ['past', 'coming'], true) || in_array($type, ['number', 'money'], true) ? 'number' : ($type === 'date' ? 'date' : 'text') }}" step="any" value="{{ $value }}" class="kade-input">@endif</div>@endforeach
    <button class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button></form>@endif
@if($bar !== false && count($result['rows']) > 1 && count($result['rows']) <= 15)<section class="card p-5 mb-4"><h2 class="font-semibold mb-4">{{ $result['columns'][$bar]['label'] }} by {{ strtolower($result['columns'][0]['label']) }}</h2><x-share-bars :rows="collect($result['rows'])->mapWithKeys(fn ($row) => [(string) ($row[0] ?: 'Not set') => (float) $row[$bar]])->sortDesc()" /></section>@endif
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr>@foreach($result['columns'] as $column)<th @class(['text-right' => in_array($column['type'], ['money', 'number'], true)])>{{ $column['label'] }}</th>@endforeach</tr></thead><tbody>
    @forelse($result['rows'] as $row)<tr>@foreach($row as $i => $value)@php $type = $result['columns'][$i]['type']; @endphp<td @class(['text-right tabular-nums' => in_array($type, ['money', 'number'], true), 'whitespace-nowrap' => $type === 'date'])>@if($value === null || $value === '')—@elseif($type === 'money'){{ number_format((float) $value) }}@elseif($type === 'number'){{ is_numeric($value) ? rtrim(rtrim(number_format((float) $value, 2), '0'), '.') : $value }}@elseif($type === 'date'){{ date('d M Y', strtotime($value)) }}@elseif($type === 'yes'){{ $value ? 'Yes' : 'No' }}@else{{ str_replace('_', ' ', $value) }}@endif</td>@endforeach</tr>
    @empty<tr><td colspan="{{ count($result['columns']) }}"><x-empty icon="ph-table" title="No rows" subtitle="Nothing fits the conditions." /></td></tr>@endforelse</tbody>
    @if($result['rows'] && ! $result['more'] && collect($result['totals'])->filter(fn ($total) => $total !== null)->isNotEmpty())<tfoot><tr class="font-semibold">@foreach($result['totals'] as $total)<td class="text-right tabular-nums">{{ $total === null ? '' : number_format($total) }}</td>@endforeach</tr></tfoot>@endif
</table></div></section>
@if($result['more'])<p class="text-sm text-gray-600 mt-3">Only the first {{ number_format(count($result['rows'])) }} rows are shown. The download has more.</p>@endif
@endsection
