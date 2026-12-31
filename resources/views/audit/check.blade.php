@extends('layouts.app')
@section('title', $check['title'].' - FedhaDesk')
@section('content')
@php use App\Support\Money; $sum = $all->sum(fn ($row) => abs((float) $row['amount'])); $people = $all->pluck('who')->filter()->countBy()->sortDesc(); $days = $all->pluck('on')->filter()->sort(); @endphp
<x-page-head title="{{ $check['title'] }}" subtitle="{{ $check['why'] }}" :back="true" :backUrl="route('audit.index', $period->query())">
    <x-slot:actions>@if($all->isNotEmpty())<a href="{{ route('audit.check', [$key] + $period->query() + ['export' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a> <button type="button" data-audit class="kade-btn kade-btn-primary" onclick="openModal('raiseFinding')"><i class="ph ph-flag"></i> Write a finding</button>@endif</x-slot:actions>
</x-page-head>
<x-period-filter :period="$period" route="audit.check" :params="[$key]" />
<x-stat-cards :cards="[
    ['ph-magnifying-glass', 'To look into', number_format($all->count()), $check['risk'].' risk'],
    ['ph-coins', 'Amount', Money::short($sum), $all->count() ? 'Average '.Money::short($sum / $all->count()) : 'Nothing found'],
    ['ph-user', 'Most often', $people->keys()->first() ?? 'Nobody', $people->isEmpty() ? 'No name on these records' : $people->first().' of '.$all->count()],
    ['ph-flag', 'Findings', number_format($raised->count()), $raised->isEmpty() ? 'None written about this yet' : $raised->where('status', 'Closed')->count().' closed'],
]" />
<section class="card">
    <form method="GET" class="list-tools no-print" role="search">@foreach($period->query() as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
        <label class="list-search"><i class="ph ph-magnifying-glass" aria-hidden="true"></i><input type="search" name="search" value="{{ request('search') }}" placeholder="Search this list" aria-label="Search this list" maxlength="100"></label><span class="list-total">{{ number_format($rows->total()) }} {{ request()->filled('search') ? 'found' : 'in all' }}</span></form>
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-file-text">Record</th><th>What to look at</th><th>Who</th><th>Date</th><th class="text-right">Amount (TZS)</th></tr></thead><tbody>
        @forelse($rows as $row)<tr>
            <td class="whitespace-nowrap font-medium">@if($row['link'])<a href="{{ $row['link'] }}" class="hover:underline">{{ $row['what'] }}</a>@else{{ $row['what'] }}@endif</td>
            <td class="min-w-64">{{ $row['detail'] }}</td><td class="whitespace-nowrap">{{ $row['who'] ?? '—' }}</td><td class="whitespace-nowrap">{{ $row['on'] ? \Carbon\Carbon::parse($row['on'])->format('d M Y') : '—' }}</td>
            <td class="text-right tabular-nums font-semibold whitespace-nowrap {{ $row['amount'] < 0 ? 'text-red-700' : '' }}">{{ $row['amount'] === null ? '—' : number_format($row['amount'], fmod($row['amount'], 1) == 0 ? 0 : 2) }}</td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-seal-check" title="Nothing found" subtitle="Every record in these dates passed this check." /></td></tr>@endforelse
    </tbody></table></div></section>
@if($rows->hasPages())<div class="mt-4">{{ $rows->links() }}</div>@endif
@include('audit._raise_modal', ['title' => $check['title'], 'risk_level' => $check['risk'], 'amount' => $sum, 'detail' => $all->take(15)->map(fn ($row) => $row['what'].': '.$row['detail'])->implode("\n").($all->count() > 15 ? "\nand ".($all->count() - 15).' more.' : '')])
@endsection
