@extends('layouts.app')
@section('title', 'Own reports - FedhaDesk')
@section('content')
<x-page-head title="Own reports" subtitle="Choose the columns and conditions yourself">@can('reports.build')<x-slot:actions><a href="{{ route('reports.own.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New report</a></x-slot:actions> @endcan</x-page-head>
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-chart-bar">Name</th><th>About</th><th>Made by</th><th>Seen by</th></tr></thead><tbody>
    @forelse($reports as $report)<tr><td><a class="font-medium hover:underline" href="{{ route('reports.own.show', $report) }}">{{ $report->name }}</a>@if($report->description)<span class="block text-gray-600">{{ $report->description }}</span>@endif</td><td>{{ $sources[$report->source]['name'] }}</td><td>{{ $report->author?->name ?? '—' }}</td><td>{{ $report->for_all ? 'All staff with reports' : 'Only me' }}</td></tr>
    @empty<tr><td colspan="4"><x-empty icon="ph-table" title="No own reports" subtitle="When a report you need is not in the menu, make it here." /></td></tr>@endforelse
</tbody></table></div></section>
@endsection
