@extends('layouts.app')
@section('title', $survey->name.' - FedhaDesk')
@section('content')
<x-page-head :title="e($survey->name)" :subtitle="e($survey->description ?: ($survey->isOpen() ? 'Open for answers' : 'Closed'))" back="1" :backUrl="route('surveys.index')"><x-slot:actions>
    @if($clients)<a href="{{ route('surveys.show', ['survey' => $survey, 'export' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-download-simple"></i> Download</a>@else<form method="POST" action="{{ route('surveys.destroy', $survey) }}" data-confirm="Remove this survey?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline"><i class="ph ph-trash"></i> Remove</button></form>@endif
    <a href="{{ route('surveys.edit', $survey) }}" class="kade-btn kade-btn-primary"><i class="ph ph-pencil-simple"></i> Edit</a></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-users" tone="brand" label="Clients asked" :value="number_format($clients)" hint2="The newest answer counts" />
    <x-stat-card icon="ph-chat-circle-text" label="Answers in all" :value="number_format($answered)" hint2="Every time it was asked" />
    <x-stat-card icon="ph-gauge" tone="green" label="Average score" :value="$clients ? number_format($average, 1) : '—'" hint2="Of the newest answers" />
    <x-stat-card icon="ph-percent" tone="gold" label="Average likelihood" :value="$likelihood !== null ? number_format($likelihood, 1).'%' : '—'" hint2="Of the newest answers" />
</div>
<div class="grid lg:grid-cols-3 gap-4">
    <section class="card p-5"><h2 class="font-semibold mb-4">Results</h2>
        <div class="space-y-3">@forelse($bands as $band => $count)<div><div class="flex justify-between gap-3 text-sm"><span>{{ $band }}</span><span class="tabular-nums text-gray-600">{{ number_format($count) }} ({{ round($count / $clients * 100) }}%)</span></div><div class="progress mt-1.5"><div class="progress-fill" style="width:{{ round($count / $clients * 100) }}%;background:#6E72A8"></div></div></div>@empty<p class="text-sm text-gray-600">Nobody answered yet.</p>@endforelse</div>
        <p class="text-sm text-gray-600 mt-4">Only the newest answers of each client are counted.</p></section>
    <section class="card lg:col-span-2"><x-list-tools :rows="$replies" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Date</th><th>Client</th><th>Branch</th><th class="text-right">Score</th><th>Result</th><th>Asked by</th></tr></thead><tbody>
        @forelse($replies as $reply)<tr><td class="whitespace-nowrap">{{ $reply->taken_on->format('d M Y') }}</td><td>@if($reply->client)<a class="hover:underline" href="{{ route('clients.show', $reply->client) }}">{{ $reply->client->full_name }}</a>@else Removed @endif</td><td>{{ $reply->client?->branch?->name ?? '—' }}</td><td class="text-right tabular-nums">{{ $reply->score }}</td><td>{{ $reply->band ?? '—' }}</td><td>{{ $reply->user?->name ?? '—' }}</td></tr>
        @empty<tr><td colspan="6"><x-empty icon="ph-clipboard-text" title="No answers yet" subtitle="Open a client and choose this survey." /></td></tr>@endforelse
    </tbody></table></div><div class="p-4">{{ $replies->links() }}</div></section>
</div>
@endsection
