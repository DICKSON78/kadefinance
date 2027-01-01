@extends('layouts.app')
@section('title', 'Credit Profiles - FedhaDesk')
@section('content')
@php $tones = ['Prime' => 'green', 'Acceptable' => 'blue', 'Watch' => 'amber', 'High_Risk' => 'red']; $all = $counts->sum(); @endphp
<x-page-head title="Credit Profiles" subtitle="A score that shows how every point was reached"><x-slot:actions><a href="{{ route('credit.monitor') }}" class="kade-btn kade-btn-outline"><i class="ph ph-bell"></i> Watchlist</a></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-gauge" label="Average score" :value="$all ? number_format($average) : '—'" hint2="Last score of each client" />
    <x-stat-card icon="ph-thumbs-up" label="Good to lend to" :value="number_format(($counts['Prime'] ?? 0) + ($counts['Acceptable'] ?? 0))" :hint2="\App\Support\Money::share(($counts['Prime'] ?? 0) + ($counts['Acceptable'] ?? 0), $all, 'of those scored')" />
    <x-stat-card icon="ph-warning" label="High risk" :value="number_format($counts['High_Risk'] ?? 0)" :hint2="number_format($counts['Watch'] ?? 0).' more to watch'" />
    <x-stat-card icon="ph-user" label="No score yet" :value="number_format($without)" hint2="Open one to score them" />
</div>
<div class="flex gap-2 mb-4 overflow-x-auto pb-1">@foreach(['' => 'All', 'Prime' => 'Prime', 'Acceptable' => 'Acceptable', 'Watch' => 'Watch', 'High_Risk' => 'High risk', 'none' => 'No score yet'] as $value => $label)<a href="{{ route('credit.index', array_filter(['rating' => $value])) }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm {{ (string) $show === $value ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$clients" placeholder="Name, phone or ID number" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>Score</th><th>Scored</th><th>Credit bureau</th><th></th></tr></thead><tbody>
    @forelse($clients as $client)@php $score = $client->latestScore; $report = $client->bureauReports->first(); @endphp<tr>
        <td><x-person :of="$client" :sub="$client->client_no" /></td>
        <td>@if($score)<span class="font-semibold tabular-nums mr-2">{{ $score->score }}</span><span class="badge badge-{{ $tones[$score->rating] ?? 'gray' }}">{{ str_replace('_', ' ', $score->rating) }}</span>@else<span class="text-gray-600">Not yet</span>@endif</td>
        <td>@if($score){{ $score->created_at->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $score->generatedBy?->name }}</span>@else — @endif</td>
        <td>@if($report){{ $report->reported_on->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $report->bureau }}</span>@elseif(! $client->consent_shared)<span class="text-gray-600">Has not agreed</span>@else<span class="text-gray-600">No report</span>@endif</td>
        <td class="text-right"><a href="{{ route('credit.index', ['client_id' => $client->id]) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-gauge" title="Nobody here" subtitle="Look for another name or choose All." /></td></tr>@endforelse
</tbody></table></div>@if($clients->hasPages())<div class="p-4">{{ $clients->links() }}</div>@endif</section>
@endsection
