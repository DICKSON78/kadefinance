@extends('layouts.app')

@section('title', 'Renewals - FedhaDesk')

@section('content')
@php use App\Support\Money; @endphp
@include('partials.module-tabs', ['module' => 'ins'])
<x-page-head title="Renewals" subtitle="Policies that end soon, or ended within the last 30 days">
    <x-slot:actions>@foreach([30, 60, 90] as $choice)<a href="{{ route('ins.renewals', ['days' => $choice]) }}" class="kade-chip {{ $days === $choice ? 'active' : '' }}">{{ $choice }} days</a>@endforeach</x-slot:actions>
</x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-arrows-clockwise" label="To renew" :value="number_format($policies->count())" :hint2="'In the next '.$days.' days'" />
    <x-stat-card icon="ph-money" label="Premium at stake" :value="Money::short($policies->sum('premium'))" hint2="If all of them renew" />
    <x-stat-card icon="ph-calendar-x" label="Already ended" :value="number_format($policies->filter(fn ($policy) => $policy->ends_on->lt(today()))->count())" hint2="No cover now" />
    <x-stat-card icon="ph-file-text" label="Renewal started" :value="number_format($started->count())" hint2="A new offer is made" />
</div>
<section class="card">
    <div class="overflow-x-auto [&_td]:whitespace-nowrap">
        <table class="kade-table">
            <thead><tr><th>Policy</th><th>Customer</th><th>Product</th><th>Ends</th><th class="text-right">Premium</th><th class="text-right">Claims</th><th></th></tr></thead>
            <tbody>
                @forelse($policies as $policy)
                    @php $left = (int) today()->diffInDays($policy->ends_on); @endphp
                    <tr>
                        <td><a href="{{ route('ins.policies.show', $policy) }}" class="font-medium hover:underline">{{ $policy->policy_no }}</a><span class="block text-xs text-gray-600">{{ $policy->intermediary?->name ?? 'Direct' }}</span></td>
                        <td>{{ $policy->customer->name }}<span class="block text-xs text-gray-600">{{ $policy->customer->phone }}</span></td>
                        <td>{{ $policy->product->name }}</td>
                        <td><span class="badge {{ $left < 0 ? 'badge-red' : ($left <= 30 ? 'badge-amber' : 'badge-blue') }}">{{ $policy->ends_on->format('d M Y') }}</span></td>
                        <td class="text-right tabular-nums">{{ number_format($policy->premium) }}</td>
                        <td class="text-right tabular-nums">{{ $policy->claims_count }}</td>
                        <td class="text-right">@can('ins.underwrite')<form method="POST" action="{{ route('ins.policies.renew', $policy) }}">@csrf<button type="submit" class="kade-btn kade-btn-primary kade-btn-xs">Renew</button></form>@endcan</td>
                    </tr>
                @empty
                    <tr><td colspan="7"><x-empty icon="ph-check-circle" title="Nothing to renew" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@if($started->isNotEmpty())
    <section class="card mt-4">
        <div class="card-header"><h2 class="font-semibold">Renewal started</h2></div>
        <div class="divide-y divide-gray-100">
            @foreach($started as $policy)
                <a href="{{ route('ins.policies.show', $policy->renewal) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50">
                    <span class="min-w-0"><span class="font-medium text-sm">{{ $policy->customer->name }}</span><span class="block text-xs text-gray-600">{{ $policy->policy_no }} is followed by {{ $policy->renewal->number() }}</span></span>
                    <span class="badge badge-{{ $policy->renewal->tone() }}">{{ $policy->renewal->stage() }}</span>
                </a>
            @endforeach
        </div>
    </section>
@endif
@endsection
