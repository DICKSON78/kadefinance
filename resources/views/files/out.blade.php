@extends('layouts.app')
@section('title', 'Papers taken out - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="Papers taken out" subtitle="Who has the paper itself, and when it comes back" />
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['out' => 'Out now', 'back' => 'Came back'] as $key => $name)<a href="{{ route('files.out', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $name }}</a>@endforeach</div>
<section class="card"><x-list-tools :rows="$loans" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-file-text">File</th><th>Who</th><th>Taken</th><th>{{ $show === 'out' ? 'Back by' : 'Came back' }}</th><th>What for</th><th></th></tr></thead><tbody>
    @forelse($loans as $loan)<tr><td><a href="{{ route('files.show', $loan->file) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $loan->file->shownName() }}</a><span class="block text-xs text-gray-600">{{ $loan->file->number }}, {{ $loan->file->cabinet->name }}</span></td><td>@if($loan->user)<x-person :of="$loan->user" />@else{{ $loan->name }}@endif</td><td class="whitespace-nowrap">{{ $loan->taken_at->format('d M Y') }}<span class="block text-xs text-gray-600">Given by {{ $loan->giver?->name ?? '–' }}</span></td>
        <td class="whitespace-nowrap {{ $loan->isLate() ? 'text-red-700 font-medium' : '' }}">{{ ($show === 'out' ? $loan->back_by : $loan->returned_at)->format('d M Y') }}{{ $loan->isLate() ? ', late' : '' }}</td><td>{{ $loan->reason ?: '–' }}</td>
        <td class="text-right">@unless($loan->returned_at)<form method="POST" action="{{ route('files.back', $loan) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">It is back</button></form>@endunless</td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-hand-arrow-up" :title="$show === 'out' ? 'Every paper is in its place' : 'No paper was taken out yet'" subtitle="Write it on the page of the file when somebody takes the paper." /></td></tr>@endforelse</tbody></table></div>@if($loans->hasPages())<div class="px-5 py-4">{{ $loans->links() }}</div>@endif</section>
@endsection
