@extends('layouts.app')

@section('title', 'Claims - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Claims" subtitle="Losses reported by customers and what happens to them">
    <x-slot:actions>@can('ins.claims')<a href="{{ route('ins.claims.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> Report a claim</a>@endcan</x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-first-aid-kit" label="Open" :value="number_format($open)" :href="route('ins.claims.index')" hint2="Being worked on" />
    <x-stat-card icon="ph-clock-countdown" label="Past the time allowed" :value="number_format($late)" :href="route('ins.claims.index', ['status' => 'late'])" hint2="Answer these first" />
    <x-stat-card icon="ph-vault" label="Set aside" :value="Money::short($reserve)" hint2="For claims still open" />
    <x-stat-card icon="ph-hand-deposit" label="Paid this year" :value="Money::short($paidThisYear)" :hint2="'Since January '.today()->year" />
</div>
<section class="card">
    <form method="GET" class="p-4 grid sm:grid-cols-[1fr_auto_auto] gap-3 border-b border-gray-100">
        <x-form.input name="search" icon="ph-magnifying-glass" value="{{ request('search') }}" placeholder="Claim, policy or claimant" aria-label="Search" />
        <x-form.select name="status" aria-label="Status"><option value="open" @selected($status === 'open')>All open</option><option value="late" @selected($status === 'late')>Past the time allowed</option><option value="flagged" @selected($status === 'flagged')>With something to look at ({{ $flagged }})</option>@foreach(['Registered', 'Assessment', 'Approved', 'Settled', 'Rejected'] as $value)<option value="{{ $value }}" @selected($status === $value)>{{ $value }} ({{ $counts[$value] ?? 0 }})</option>@endforeach<option value="all" @selected($status === 'all')>All</option></x-form.select>
        <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-funnel"></i> Filter</button>
    </form>
    <x-list-tools :rows="$claims" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
        <thead><tr><th>Claim</th><th>Customer</th><th>Loss</th><th class="text-right">Set aside</th><th class="text-right">Paid</th><th>Next step</th><th>Status</th></tr></thead>
        <tbody>@forelse($claims as $claim)
            @php $next = $claim->nextStep(); @endphp
            <tr><td><a href="{{ route('ins.claims.show', $claim) }}" class="font-medium hover:underline">{{ $claim->claim_no }}</a><span class="block text-xs text-gray-600">{{ $claim->policy->policy_no }}</span></td><td>{{ $claim->policy->customer->name }}<span class="block text-xs text-gray-600">{{ $claim->policy->product->name }}</span></td><td>{{ Str::limit($claim->cause, 30) }}<span class="block text-xs text-gray-600">{{ $claim->loss_on->format('d M Y') }}</span></td><td class="text-right tabular-nums">{{ number_format($claim->reserve()) }}</td><td class="text-right tabular-nums">{{ number_format($claim->total('Payment')) }}</td>
            <td class="!whitespace-normal">@if($next){{ $next['label'] }}@if($next['due'])<span class="block text-xs {{ $claim->isLate() ? 'text-red-700 font-medium' : 'text-gray-600' }}">{{ $claim->isLate() ? 'Late since' : 'By' }} {{ $next['due']->format('d M Y') }}</span>@endif @else — @endif</td><td><span class="badge badge-{{ $claim->tone() }}">{{ $claim->status }}</span></td></tr>
        @empty<tr><td colspan="7"><x-empty icon="ph-check-circle" title="No claims here" /></td></tr>@endforelse</tbody>
    </table></div>
    @if($claims->hasPages())<div class="p-4">{{ $claims->links() }}</div>@endif
</section>
@endsection
