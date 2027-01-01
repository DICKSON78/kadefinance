@extends('layouts.app')
@section('title', 'Who stays - FedhaDesk')
@section('content')
@php use App\Models\Client; $gone = $why->sum(); $rate = $finished ? (int) round($stayed / $finished * 100) : null; @endphp
<x-page-head title="Who Stays" subtitle="Borrowers who came back after a loan, and why others left" />
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-heart" label="Came back" :value="$rate === null ? '—' : $rate.'%'" hint2="Within 60 days of their last loan" />
    <x-stat-card icon="ph-check-circle" label="Paid off a loan" :value="number_format($finished)" hint2="In 12 months" />
    <x-stat-card icon="ph-sign-out" label="Left" :value="number_format($gone)" hint2="Written down in 12 months" />
    <x-stat-card icon="ph-question" label="Most often" :value="$why->isEmpty() ? '—' : number_format($why->first())" :hint2="$why->isEmpty() ? 'Nobody left' : (Client::LEFT_FOR[$why->keys()->first()] ?? '')" />
</div>
<div class="grid lg:grid-cols-2 gap-4 mb-4">
    <section class="card p-5"><h2 class="font-semibold">After a loan was paid off</h2><x-chart class="h-56 mt-4" title="Loans paid off per month, and how many borrowers came back" :money="false" :labels="$months->keys()" :sets="[['label' => 'Paid off', 'values' => $months->pluck('finished'), 'color' => '#6E72A8'], ['label' => 'Came back', 'values' => $months->pluck('stayed'), 'color' => '#F69872']]" /></section>
    <section class="card p-5"><h2 class="font-semibold mb-4">Why they left</h2>@if($why->isEmpty())<x-empty icon="ph-smiley" title="Nobody was written down" subtitle="Open a client and press Left." />@else<ul class="space-y-3">@foreach($why as $reason => $number)<li><div class="flex justify-between text-sm"><span>{{ Client::LEFT_FOR[$reason] ?? $reason }}</span><b class="font-semibold">{{ $number }}</b></div><div class="h-2 rounded-full bg-[#E4E6F4] mt-1.5"><div class="h-full rounded-full bg-[#6E72A8]" style="width: {{ $number / $gone * 100 }}%"></div></div></li>@endforeach</ul>@endif</section>
</div>
<section class="card"><x-list-tools :rows="$clients" placeholder="Name, phone or client number" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>Left on</th><th>Why</th><th>What they said</th><th></th></tr></thead><tbody>
    @forelse($clients as $one)<tr><td><x-person :of="$one" :sub="$one->phone" /></td><td class="whitespace-nowrap">{{ $one->left_on->format('d M Y') }}</td><td>{{ Client::LEFT_FOR[$one->left_reason] ?? '' }}</td><td>{{ $one->left_note ?: '—' }}</td><td class="text-right"><a href="{{ route('clients.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-heart" title="Nobody left" subtitle="Those you write down show here." /></td></tr>@endforelse
</tbody></table></div>@if($clients->hasPages())<div class="p-4">{{ $clients->links() }}</div>@endif</section>
@endsection
