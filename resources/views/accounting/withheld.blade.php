@extends('layouts.app')
@section('title', 'Tax kept back - FedhaDesk')
@section('content')
@php use App\Services\Taxes; use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Tax kept back" subtitle="From whom, how much, and the certificate each of them is given"><x-slot:actions><a class="kade-btn kade-btn-outline" href="{{ route('accounting.withheld', array_filter(['month' => $month]) + ['export' => 'csv']) }}"><i class="ph ph-file-csv"></i> List for the return</a></x-slot:actions></x-page-head>
<section class="card p-4 mb-4"><form method="GET" class="flex flex-wrap items-end gap-3"><div><label class="form-label" for="month">Month</label><x-form.input type="month" id="month" name="month" value="{{ $month }}" /></div><button class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>@if($month)<a class="kade-btn kade-btn-outline" href="{{ route('accounting.withheld') }}">All months</a>@endif</form></section>
<x-stat-cards :cards="[
    ['ph-scales', 'Kept back', Money::short($total), 'On payments of '.Money::short($base)],
    ['ph-hourglass-medium', 'Not handed over', Money::short($waiting), $waiting > 0 ? 'Due in the month after' : 'All of it reached TRA'],
    ['ph-users-three', 'Paid with tax', number_format($people), 'People and companies'],
    ['ph-identification-card', 'Without a TIN', number_format($noTin), $noTin ? 'The return asks for it' : 'Every one has a TIN'],
]" />
<x-data-card :rows="$rows" title="Payments with tax" :count="$rows->total()"><table class="kade-table"><thead><tr><th>Date</th><th>Paid to</th><th>Tax</th><th class="text-right">Price without VAT</th><th class="text-right">Rate</th><th class="text-right">Kept back</th><th>Handed over</th><th></th></tr></thead><tbody>
    @forelse($rows as $row)<tr><td class="whitespace-nowrap">{{ $row->withheld_on->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $row->number() }}</span></td><td><span class="font-medium">{{ $row->payee }}</span><span class="block text-xs text-gray-600">{{ $row->tin ? 'TIN '.$row->tin : 'No TIN' }}</span></td><td>{{ Taxes::kindName($row) }}<span class="block text-xs text-gray-600">{{ $row->what_for }}</span></td><td class="text-right tabular-nums">{{ number_format($row->base) }}</td><td class="text-right tabular-nums">{{ $row->rate }}%</td><td class="text-right tabular-nums font-semibold">{{ number_format($row->amount) }}</td><td class="whitespace-nowrap">{{ $row->payment?->paid_on->format('d M Y') ?? 'Not yet' }}</td><td class="text-right">@if(in_array($row->id, $standing, true))@include('accounting._certificate')@else<span class="badge badge-gray">Taken back</span>@endif</td></tr>
    @empty<tr><td colspan="8"><x-empty icon="ph-certificate" title="No tax was kept back" subtitle="Choose the kind of tax when you record an expense or a bill." /></td></tr>@endforelse</tbody></table></x-data-card>
@if($rows->hasPages())<div class="mt-4">{{ $rows->links() }}</div>@endif
@endsection
