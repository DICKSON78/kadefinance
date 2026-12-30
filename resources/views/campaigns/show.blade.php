@extends('layouts.app')
@section('title', $campaign->name.' - FedhaDesk')
@section('content')
<x-page-head :title="e($campaign->name)" :subtitle="\App\Models\Campaign::CHANNELS[$campaign->channel]" back="1" :backUrl="route('campaigns.index')"><x-slot:actions>
    <form method="POST" action="{{ route('campaigns.copy', $campaign) }}">@csrf<button class="kade-btn kade-btn-outline"><i class="ph ph-copy"></i> Copy</button></form>
    @if($campaign->status !== 'Done')<a href="{{ route('campaigns.edit', $campaign) }}" class="kade-btn kade-btn-outline"><i class="ph ph-pencil-simple"></i> Edit</a>@endif
    @unless($counts['Sent'] ?? 0)<form method="POST" action="{{ route('campaigns.destroy', $campaign) }}" data-confirm="Remove this campaign?">@csrf @method('DELETE')<button class="kade-btn kade-btn-outline"><i class="ph ph-trash"></i> Remove</button></form>@endunless
    @if($campaign->status === 'Active')<form method="POST" action="{{ route('campaigns.pause', $campaign) }}" data-confirm="Stop this campaign? Messages that have not left are held back.">@csrf<button class="kade-btn kade-btn-primary"><i class="ph ph-pause"></i> Stop</button></form>
    @elseif($campaign->status !== 'Done')<form method="POST" action="{{ route('campaigns.start', $campaign) }}" data-confirm="{{ $campaign->event ? 'Start this campaign?' : 'Start this campaign? It reaches '.number_format($reach).' clients today.' }}">@csrf<button class="kade-btn kade-btn-primary"><i class="ph ph-paper-plane-tilt"></i> Start</button></form>@endif
</x-slot:actions></x-page-head>
<div class="grid lg:grid-cols-3 gap-4 mb-4">
    <section class="card p-5 lg:col-span-2"><h2 class="font-semibold mb-3">Message</h2>@if($campaign->subject)<p class="text-sm font-medium mb-2">{{ $campaign->subject }}</p>@endif<p class="text-sm whitespace-pre-line break-words">{{ $campaign->message }}</p>
        @if($examples)<h3 class="text-sm font-semibold mt-5 mb-2">How it reads</h3><div class="space-y-2">@foreach($examples as $example)<div class="rounded-lg bg-gray-50 p-3 text-sm"><p class="text-gray-600 mb-1">{{ $example['client']->full_name }}</p><p class="whitespace-pre-line break-words">{{ $example['text'] }}</p></div>@endforeach</div>@endif</section>
    <section class="card p-5"><h2 class="font-semibold mb-3">Details</h2><dl class="space-y-3 text-sm">
        <div><dt class="text-gray-600">Status</dt><dd>@include('campaigns._status')</dd></div>
        <div><dt class="text-gray-600">When</dt><dd class="font-medium">{{ $campaign->event ? \App\Models\Campaign::EVENTS[$campaign->event] : \App\Models\Campaign::REPEATS[$campaign->repeats] }}</dd></div>
        @if($campaign->next_at)<div><dt class="text-gray-600">Next time</dt><dd class="font-medium">{{ $campaign->next_at->format('d M Y, H:i') }}</dd></div>@endif
        @if($campaign->last_ran_at)<div><dt class="text-gray-600">Last time</dt><dd class="font-medium">{{ $campaign->last_ran_at->format('d M Y, H:i') }}</dd></div>@endif
        <div><dt class="text-gray-600">Who</dt><dd class="font-medium">{{ $campaign->event ? 'The client it happened to' : \App\Models\Campaign::AUDIENCES[$campaign->audience].' ('.number_format($reach).' today)' }}</dd></div>
        @foreach($filters as $label => $value)<div><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>@endforeach
    </dl></section>
</div>
<section class="card"><div class="p-5 flex flex-wrap items-center justify-between gap-2"><h2 class="font-semibold">Messages</h2><p class="text-sm text-gray-600">@forelse($counts as $status => $count){{ $loop->first ? '' : ', ' }}{{ number_format($count) }} {{ strtolower($status) }}@empty None yet @endforelse</p></div>
    <x-list-tools :rows="$messages" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>Message</th><th>Written</th><th>Status</th></tr></thead><tbody>
    @forelse($messages as $message)<tr><td class="whitespace-nowrap">@if($message->client)<a class="hover:underline" href="{{ route('clients.show', $message->client) }}">{{ $message->client->full_name }}</a>@else Removed @endif</td><td class="min-w-64">{{ Str::limit($message->text, 160) }}</td><td class="whitespace-nowrap">{{ $message->created_at->format('d M Y H:i') }}</td><td><span class="badge badge-{{ ['Sent' => 'green', 'Failed' => 'red', 'Waiting' => 'amber'][$message->status] ?? 'gray' }}">{{ $message->status }}</span></td></tr>
    @empty<tr><td colspan="4"><x-empty icon="ph-chat-circle-text" title="No messages yet" subtitle="They show here once the campaign has run." /></td></tr>@endforelse
</tbody></table></div></section>
<div class="mt-4">{{ $messages->links() }}</div>
@endsection
