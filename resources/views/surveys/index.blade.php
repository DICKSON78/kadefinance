@extends('layouts.app')
@section('title', 'Surveys - FedhaDesk')
@section('content')
<x-page-head title="Surveys" subtitle="Measure poverty, satisfaction, or anything else that answers can show"><x-slot:actions><a href="{{ route('surveys.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New survey</a></x-slot:actions></x-page-head>
<section class="card"><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-clipboard-text">Name</th><th class="text-right">Questions</th><th class="text-right">Answered</th><th class="text-right">Average score</th><th>Open until</th><th>Status</th></tr></thead><tbody>
    @forelse($surveys as $survey)<tr><td><a class="font-medium hover:underline" href="{{ route('surveys.show', $survey) }}">{{ $survey->name }}</a></td><td class="text-right tabular-nums">{{ count($survey->questions) }}</td><td class="text-right tabular-nums">{{ number_format($survey->replies_count) }}</td><td class="text-right tabular-nums">{{ $survey->replies_count ? number_format($survey->replies_avg_score, 1) : '—' }}</td><td>{{ $survey->ends_on?->format('d M Y') ?? 'No end' }}</td><td><span class="badge badge-{{ $survey->isOpen() ? 'green' : 'gray' }}">{{ $survey->isOpen() ? 'Open' : 'Closed' }}</span></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-clipboard-text" title="No surveys" subtitle="Write the questions once, then ask them on the page of each client." /></td></tr>@endforelse
</tbody></table></div></section>
@endsection
