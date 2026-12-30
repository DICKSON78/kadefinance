@extends('layouts.app')
@section('title', 'Campaigns - FedhaDesk')
@section('content')
<x-page-head title="Campaigns" subtitle="One message to many clients"><x-slot:actions><a href="{{ route('campaigns.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New campaign</a></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-megaphone" tone="brand" label="Running" :value="number_format($totals['active'])" hint2="Switched on now" />
    <x-stat-card icon="ph-check-circle" tone="green" label="Sent this month" :value="number_format($totals['sent'])" :hint2="today()->format('F Y')" />
    <x-stat-card icon="ph-clock" tone="gold" label="Waiting" :value="number_format($totals['waiting'])" hint2="Messages not sent yet" />
    <x-stat-card icon="ph-warning" tone="red" label="Not delivered this month" :value="number_format($totals['failed'])" :hint2="today()->format('F Y')" />
</div>
<section class="card"><x-list-tools :rows="$campaigns" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-megaphone">Name</th><th>Goes to</th><th>When</th><th>By</th><th class="text-right">Sent</th><th class="text-right">Failed</th><th>Status</th></tr></thead><tbody>
    @forelse($campaigns as $campaign)
        @php $count = ($counts[$campaign->id] ?? collect())->pluck('messages', 'status'); @endphp
        <tr><td><a class="font-medium hover:underline" href="{{ route('campaigns.show', $campaign) }}">{{ $campaign->name }}</a></td><td>{{ $campaign->event ? 'That client' : \App\Models\Campaign::AUDIENCES[$campaign->audience] }}</td>
            <td>{{ $campaign->event ? \App\Models\Campaign::EVENTS[$campaign->event] : \App\Models\Campaign::REPEATS[$campaign->repeats].($campaign->next_at ? ', '.$campaign->next_at->format('d M Y H:i') : '') }}</td><td>{{ \App\Models\Campaign::CHANNELS[$campaign->channel] }}</td>
            <td class="text-right tabular-nums">{{ number_format($count['Sent'] ?? 0) }}</td><td class="text-right tabular-nums">{{ number_format($count['Failed'] ?? 0) }}</td><td>@include('campaigns._status')</td></tr>
    @empty<tr><td colspan="7"><x-empty icon="ph-megaphone" title="No campaigns" subtitle="Tell clients about a holiday, a new product, or wish them a happy birthday." /></td></tr>@endforelse
</tbody></table></div></section>
<div class="mt-4">{{ $campaigns->links() }}</div>
@endsection
