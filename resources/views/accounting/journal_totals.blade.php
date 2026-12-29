@extends('layouts.app')
@section('title', 'Journal totals - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Journal totals" subtitle="What was posted to each account, added up for a larger ledger"><x-slot:actions><a href="{{ request()->fullUrlWithQuery(['export' => 'csv']) }}" class="kade-btn kade-btn-primary"><i class="ph ph-download-simple"></i> Download</a></x-slot:actions></x-page-head>
<x-period-filter :period="$period" route="accounting.totals" :keep="['branch', 'by']">
    <div><label class="form-label" for="branch">Branch</label><x-form.select id="branch" name="branch"><option value="">All</option>@foreach($branches as $item)<option value="{{ $item->id }}" @selected($branch?->is($item))>{{ $item->name }}</option>@endforeach</x-form.select></div>
    <div><label class="form-label" for="by">Add up by</label><x-form.select id="by" name="by"><option value="">Day</option><option value="month" @selected($byMonth)>Month</option></x-form.select></div>
</x-period-filter>
<section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>{{ $byMonth ? 'Month' : 'Day' }}</th><th>Branch</th><th>Account</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td>{{ $byMonth ? \Carbon\Carbon::parse($row['when'].'-01')->format('M Y') : \Carbon\Carbon::parse($row['when'])->format('d M Y') }}</td><td>{{ $row['branch'] ?: 'None' }}</td><td>{{ $row['code'] }} {{ $row['name'] }}</td><td class="text-right tabular-nums">{{ $row['debit'] ? number_format($row['debit'], 2) : '' }}</td><td class="text-right tabular-nums">{{ $row['credit'] ? number_format($row['credit'], 2) : '' }}</td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-sigma" title="Nothing posted" subtitle="No journals were posted between these dates." /></td></tr>@endforelse
</tbody>@if($rows->isNotEmpty())<tfoot><tr class="font-semibold"><td colspan="3">Total</td><td class="text-right tabular-nums">{{ number_format($rows->sum('debit'), 2) }}</td><td class="text-right tabular-nums">{{ number_format($rows->sum('credit'), 2) }}</td></tr></tfoot>@endif</table></div></section>
@endsection
