@extends('layouts.app')
@section('title', 'Paid ahead - FedhaDesk')
@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'accounting'])
<x-page-head title="Paid ahead" subtitle="Rent, insurance and licences that were paid for months to come"><x-slot:actions><button type="button" class="kade-btn kade-btn-outline" onclick="openModal('release')"><i class="ph ph-hourglass-low"></i> Count the months</button><a href="{{ route('accounting.expenses') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Record one</a></x-slot:actions></x-page-head>
<x-stat-cards :cards="[
    ['ph-hourglass-medium', 'Still ahead', Money::short($left), $running.' '.Str::plural('payment', $running).' running'],
    ['ph-calendar-dots', 'A cost each month', Money::short($monthly), 'While they run'],
    ['ph-hand-coins', 'Paid for them', Money::short($paid), 'From the first day'],
    ['ph-clock', 'Months not counted', Money::short($due), $due > 0 ? 'They have ended already' : 'Everything is counted'],
]" />
@include('accounting._by_themselves')
<x-data-card :rows="$costs" title="All of them" :count="$costs->total()"><table class="kade-table"><thead><tr><th>What for</th><th>Account</th><th>Months</th><th class="text-right">Paid (TZS)</th><th class="text-right">Still ahead</th><th></th></tr></thead><tbody>
    @forelse($costs as $cost)<tr class="{{ $cost->stopped_at ? 'opacity-60' : '' }}"><td class="font-medium">{{ $cost->name }}<span class="block text-xs font-normal text-gray-600">{{ $cost->branch?->name }}</span></td><td>{{ $cost->account?->name }}</td><td class="whitespace-nowrap">{{ $cost->releases_count }} of {{ $cost->months }}<span class="block text-xs text-gray-600">{{ $cost->starts_on->format('M Y') }} to {{ $cost->starts_on->addMonths($cost->months - 1)->format('M Y') }}</span></td><td class="text-right tabular-nums">{{ number_format($cost->amount) }}</td><td class="text-right tabular-nums font-semibold">{{ number_format($cost->left()) }}</td>
        <td class="text-right">@if($cost->stopped_at)<span class="badge badge-gray">Taken back</span>@else<a class="kade-btn kade-btn-outline kade-btn-xs" href="{{ $cost->source === 'expense' ? route('accounting.expenses.show', $cost->source_id) : route('accounting.bills.show', $cost->source_id) }}">Open</a>@endif</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-hourglass-medium" title="Nothing is paid ahead" subtitle="Record an expense or a bill and write how many months it covers." /></td></tr>@endforelse</tbody></table></x-data-card>
@if($costs->hasPages())<div class="mt-4">{{ $costs->links() }}</div>@endif
<x-modal id="release" icon="ph-hourglass-low" title="Count the months"><form method="POST" action="{{ route('accounting.prepaid.release') }}" class="space-y-4">@csrf<x-field label="Up to and including" name="month" required hint="A month is never counted twice"><x-form.input type="month" id="release_month" name="month" max="{{ today()->format('Y-m') }}" value="{{ today()->format('Y-m') }}" required /></x-field>@include('insurer._buttons', ['modal' => 'release', 'label' => 'Post'])</form></x-modal>
@endsection
