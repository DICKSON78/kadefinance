@extends('layouts.app')
@section('title', 'Identity checks - FedhaDesk')
@section('content')
<x-page-head title="Identity checks" subtitle="Clients who were never checked, were not proved, or are due again" />
<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6"><x-stat-card icon="ph-identification-card" label="Checked" :value="number_format($good)" /><x-stat-card icon="ph-user-focus" label="To check" :value="number_format($all - $good)" /><x-stat-card icon="ph-warning" label="High risk" :value="number_format($high)" /></div>
<div class="flex flex-wrap gap-2 mb-4"><a href="{{ route('clients.checks') }}" class="kade-chip {{ request('risk') ? '' : 'active' }}">To check</a>@foreach(\App\Models\ClientCheck::RISKS as $key => $label)<a href="{{ route('clients.checks', ['risk' => $key]) }}" class="kade-chip {{ request('risk') === $key ? 'active' : '' }}">{{ $label }} risk</a>@endforeach</div>
<section class="card"><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th>Client</th><th>Number</th><th>Phone</th><th>Last check</th><th>Risk</th><th>Again on</th></tr></thead><tbody>
    @forelse($clients as $client)@php $last = $client->checks->first(); @endphp<tr><td><a class="font-medium hover:underline" href="{{ route('clients.show', $client) }}#checks">{{ $client->full_name }}</a></td><td>{{ $client->client_no }}</td><td>{{ $client->phone }}</td><td>{{ $last ? $last->checked_on->format('d M Y').($last->passed ? '' : ', not proved') : 'Never' }}</td><td>{{ $last?->risk ?? '—' }}</td><td>{{ $last?->next_on->format('d M Y') ?? '—' }}</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-check-circle" title="Nobody here" /></td></tr>@endforelse
</tbody></table></div></section><div class="mt-4">{{ $clients->links() }}</div>
@endsection
