@extends('layouts.app')

@section('title', 'Month-end reserves - FedhaDesk')

@section('content')
@php
    use App\Support\Money;
    $limit = today()->addDay()->subMonthNoOverflow()->format('Y-m');
    $columns = ['unearned' => 'Premium not earned', 'ceded_unearned' => "Reinsurers' part", 'deferred_commission' => 'Commission for days ahead', 'deferred_ceded_commission' => 'Reinsurance commission', 'ibnr' => 'Losses not reported'];
@endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Month-end reserves" subtitle="Premium becomes income day by day; the rest is held back here">
    <x-slot:actions>@if($next->format('Y-m') <= $limit)<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('close')"><i class="ph ph-calendar-check"></i> Close a month</button>@endif</x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-hourglass-medium" label="Premium not earned" :value="Money::short($now['unearned'])" hint2="As of today" />
    <x-stat-card icon="ph-share-network" label="Reinsurers' part" :value="Money::short($now['ceded_unearned'])" hint2="As of today" />
    <x-stat-card icon="ph-eye-slash" label="Losses not reported yet" :value="Money::short($now['ibnr'])" hint2="As of today" />
    <x-stat-card icon="ph-calendar-check" label="Closed up to" :value="$last?->closed_to->format('M Y') ?? 'Never'" hint2="The last month closed" />
</div>
<section class="card"><x-list-tools :rows="$closings" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Month</th>@foreach($columns as $label)<th class="text-right">{{ $label }}</th>@endforeach</tr></thead>
    <tbody>@forelse($closings as $row)<tr><td class="font-medium">{{ $row->closed_to->format('F Y') }}</td>@foreach($columns as $column => $label)<td class="text-right tabular-nums">{{ number_format($row->$column) }}</td>@endforeach</tr>@empty<tr><td colspan="6"><x-empty icon="ph-calendar-check" title="No month closed yet" subtitle="Until then the accounts show all written premium as income." /></td></tr>@endforelse</tbody>
</table></div>@if($closings->hasPages())<div class="p-4">{{ $closings->links() }}</div>@endif</section>
<x-modal id="close" icon="ph-calendar-check" title="Close a month"><form method="POST" action="{{ route('ins.closings.store') }}" class="space-y-4">@csrf
    <x-field label="Month" name="month" required :error="$errors->first('month')"><x-form.input type="month" id="month" name="month" min="{{ $last ? $next->format('Y-m') : '' }}" max="{{ $limit }}" value="{{ min($next->format('Y-m'), $limit) }}" required /></x-field>
    <p class="text-sm text-gray-600">The change since the last closing is posted to the accounts. A closed month stays closed; later changes go into the next one.</p>
    @include('insurer._buttons', ['modal' => 'close', 'label' => 'Close month'])
</form></x-modal>
@endsection
