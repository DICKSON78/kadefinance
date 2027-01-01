@extends('layouts.app')

@section('title', 'Recruitment - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'hr'])
<x-page-head title="Recruitment" subtitle="Vacancies, the people who want them, and who was taken">
    <x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('openJob')"><i class="ph ph-plus"></i> New vacancy</button></x-slot:actions>
</x-page-head>

<x-stat-cards :cards="[
    ['ph-briefcase', 'Open vacancies', number_format($openings->where('status', 'Open')->count()), number_format($openings->where('status', 'Open')->sum(fn ($one) => max(0, $one->places - $one->hired_count))).' people still needed'],
    ['ph-users-three', 'Applicants', number_format($openings->sum('applicants_count')), number_format($waiting).' not looked at yet'],
    ['ph-calendar-check', 'Interviews ahead', number_format($interviews->count()), $interviews->first()?->interview_at->format('d M, H:i') ?? 'None planned'],
    ['ph-user-check', 'Hired', number_format($openings->sum('hired_count')), 'They have a staff file'],
]" />

<div class="grid lg:grid-cols-3 gap-4 items-start">
    <section class="card {{ $interviews->isEmpty() ? 'lg:col-span-3' : 'lg:col-span-2' }} min-w-0">
        <div class="card-header"><h2 class="font-semibold">Vacancies</h2></div>
        <div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
            <thead><tr><th>Position</th><th>Branch</th><th class="text-right">Needed</th><th class="text-right">Applied</th><th class="text-right">Hired</th><th>Closes</th><th>Status</th><th></th></tr></thead>
            <tbody>@forelse($openings as $one)
                <tr><td><a href="{{ route('hr.jobs.show', $one) }}" class="font-medium hover:underline">{{ $one->title }}</a><span class="block text-xs text-gray-600">{{ $one->department }}</span></td><td>{{ $one->branch?->name ?? 'Any' }}</td><td class="text-right tabular-nums">{{ $one->places }}</td><td class="text-right tabular-nums">{{ $one->applicants_count }}</td><td class="text-right tabular-nums">{{ $one->hired_count }}</td><td>{{ $one->closes_on?->format('d M Y') ?? 'Not set' }}</td>
                    <td><span class="badge badge-{{ $one->status === 'Open' ? 'green' : 'gray' }}">{{ $one->status }}</span></td>
                    <td><div class="flex justify-end gap-1.5"><a href="{{ route('hr.jobs.show', $one) }}" class="kade-icon-btn kade-icon-btn-brand" aria-label="Open {{ $one->title }}"><i class="ph ph-eye"></i></a><x-record-actions kind="job" :record="$one" /></div></td></tr>
            @empty<tr><td colspan="8"><x-empty icon="ph-user-plus" title="No vacancies yet" subtitle="Open one and add the people who apply." /></td></tr>@endforelse</tbody>
        </table></div>
    </section>
    @if($interviews->isNotEmpty())
    <section class="card min-w-0"><div class="card-header"><h2 class="font-semibold">Interviews ahead</h2></div><div class="divide-y divide-gray-100">
        @foreach($interviews as $one)<a href="{{ route('hr.jobs.show', $one->job_opening_id) }}" class="flex items-center justify-between gap-3 px-5 py-3 hover:bg-gray-50"><x-person :of="$one" :sub="$one->opening->title" /><span class="badge badge-amber">{{ $one->interview_at->format('d M, H:i') }}</span></a>@endforeach
    </div></section>
    @endif
</div>

<x-modal id="openJob" icon="ph-briefcase" title="New vacancy" size="lg">
    <form method="POST" action="{{ route('hr.jobs.store') }}" class="space-y-4">@csrf
        @include('hr._hiring_fields', ['prefix' => 'j'])
        @include('insurer._buttons', ['modal' => 'openJob', 'label' => 'Open'])
    </form>
</x-modal>
@endsection
