@extends('layouts.app')

@section('title', $heading.' - FedhaDesk')

@section('content')
@php
    $query = array_filter(request()->only(['from', 'to', 'branch', 'compare']));
    $pdf = route($route, $query + ['as' => 'pdf']);
    $span = count($sheet->columns) + ($sheet->hasCodes ? 2 : 1);
@endphp
@include('partials.module-tabs', ['module' => 'accounting'])

<x-page-head :title="$heading" :subtitle="$about" />

@if($period)
    <x-period-filter :period="$period" :route="$route" :keep="['branch', 'compare']">
        @if($hasBranches)@include('accounting._branch_filter')@endif
        <div><label class="form-label" for="compare">Compare with</label><x-form.select id="compare" name="compare"><option value="">Best match</option><option value="year" @selected($compare === 'year')>Same days last year</option><option value="before" @selected($compare === 'before')>The time just before</option></x-form.select></div>
    </x-period-filter>
@else
    <x-date-filter :route="$route" :from="$from ?? null" :to="isset($date) ? $date->toDateString() : $to" :keep="['branch']" :as-of="isset($date)">
        @include('accounting._branch_filter')
    </x-date-filter>
@endif

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4 no-print">
    @foreach($cards as [$icon, $label, $value, $hint])
        <x-stat-card :icon="$icon" :label="$label" :value="$value" :hint2="$hint" />
    @endforeach
</div>

<x-statement :title="$sheet->title" :period="$sheet->period.($branch ? ', '.$branch->name : '')">
    <x-slot:actions>
        <a href="{{ $pdf }}" data-look="pdf" data-look-url="{{ $pdf }}" data-look-name="{{ $sheet->title }}, {{ $sheet->period }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-pdf"></i> PDF</a>
        <a href="{{ route($route, $query + ['as' => 'xlsx']) }}" class="kade-btn kade-btn-outline kade-btn-sm"><i class="ph ph-file-xls"></i> Excel</a>
    </x-slot:actions>
    <table class="invoice-lines">
        <thead><tr>@if($sheet->hasCodes)<th class="w-24">Code</th>@endif<th>Account</th>@foreach($sheet->columns as $column)<th class="num">{{ $column }}</th>@endforeach</tr></thead>
        <tbody>
            @forelse($sheet->rows as $row)
                @if($row['kind'] === 'section')
                    <tr class="is-section"><td colspan="{{ $span }}">{{ $row['label'] }}</td></tr>
                @else
                    <tr @class(['is-total' => $row['kind'] === 'total', 'is-grand' => $row['kind'] === 'grand'])>
                        @if($sheet->hasCodes)<td>{{ $row['code'] }}</td>@endif
                        <td class="wrap">@if($row['account'])<a href="{{ route('accounting.ledger', ['coa_id' => $row['account']] + $ledger) }}">{{ $row['label'] }}</a>@else{{ $row['label'] }}@endif</td>
                        @foreach($row['values'] as $value)<td class="num">{{ \App\Support\Sheet::figure($value) }}</td>@endforeach
                    </tr>
                @endif
            @empty
                <tr><td colspan="{{ $span }}"><x-empty icon="ph-scales" title="Nothing posted" subtitle="No journals were posted between these dates." /></td></tr>
            @endforelse
        </tbody>
    </table>
    @if($sheet->note)
        <x-slot:footer>{{ $sheet->note }}</x-slot:footer>
    @endif
</x-statement>
@endsection
