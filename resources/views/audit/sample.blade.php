@extends('layouts.app')
@section('title', 'Samples - FedhaDesk')
@section('content')
@php use App\Support\Money; $rows = $sample['rows']; $picked = $rows->sum('amount'); $keep = ['kind' => $kind, 'size' => $size, 'seed' => $seed] + $period->query(); @endphp
<x-page-head title="Samples" subtitle="Records to compare with the papers: the largest, and others left to chance"><x-slot:actions><a href="{{ route('audit.sample', $keep + ['export' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-csv"></i> Working paper</a></x-slot:actions></x-page-head>
<section class="card p-4 mb-4 no-print"><form method="GET" data-manual class="grid grid-cols-2 lg:grid-cols-6 items-end gap-3">
    <div><label class="form-label" for="kind">Records</label><x-form.select id="kind" name="kind">@foreach($kinds as $value => $label)<option value="{{ $value }}" @selected($kind === $value)>{{ $label }}</option>@endforeach</x-form.select></div>
    <div><label class="form-label" for="from">From</label><x-form.input type="date" id="from" name="from" value="{{ $period->start->toDateString() }}" /></div>
    <div><label class="form-label" for="to">To</label><x-form.input type="date" id="to" name="to" value="{{ $period->end->toDateString() }}" /></div>
    <div><label class="form-label" for="size">How many</label><x-form.input type="number" id="size" name="size" min="3" max="200" value="{{ $size }}" /></div>
    <div><label class="form-label" for="seed">Draw number</label><x-form.input type="number" id="seed" name="seed" min="1" max="999999" value="{{ $seed }}" /></div>
    <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-dice-five"></i> Draw</button></form></section>
<x-stat-cards :cards="[
    ['ph-stack', 'All records', number_format($sample['all']), Money::short($sample['total']).' in these dates'],
    ['ph-dice-five', 'Picked', number_format($rows->count()), $rows->where('why', 'Largest')->count().' largest, '.$rows->where('why', 'By chance')->count().' by chance'],
    ['ph-coins', 'Covered', $sample['total'] > 0 ? round($picked / $sample['total'] * 100).'%' : '0%', Money::short($picked).' of the money'],
    ['ph-hash', 'Draw number', (string) $seed, 'Always picks the same records'],
]" />
<section class="card"><div class="card-header"><h2 class="font-semibold">{{ $kinds[$kind] }}</h2></div><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-file-text">Record</th><th>Papers to see</th><th>Date</th><th class="text-right">Amount (TZS)</th><th>Picked</th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td class="whitespace-nowrap font-medium"><a href="{{ $row['link'] }}" class="hover:underline">{{ $row['what'] }}</a></td><td class="min-w-64">{{ $row['detail'] }}</td><td class="whitespace-nowrap">{{ \Carbon\Carbon::parse($row['on'])->format('d M Y') }}</td><td class="text-right tabular-nums font-semibold whitespace-nowrap">{{ number_format($row['amount']) }}</td><td class="whitespace-nowrap"><span class="badge badge-{{ $row['why'] === 'Largest' ? 'amber' : 'blue' }}">{{ $row['why'] }}</span></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-dice-five" title="No records in these dates" /></td></tr>@endforelse
</tbody></table></div></section>
@endsection
