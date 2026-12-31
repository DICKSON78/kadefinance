@extends('layouts.app')

@section('title', 'Groups - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Groups" subtitle="Open a group to see its meetings, money and members">
    <x-slot:actions>
        <form method="GET" class="no-print"><x-form.input name="q" type="search" value="{{ request('q') }}" placeholder="Search a group" aria-label="Search a group" /></form>
        <a href="{{ route('vicoba.create') }}" class="kade-btn kade-btn-primary"><i class="ph ph-plus"></i> New group</a>
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

@if($groups->isEmpty() && ! request('q'))
    @include('vicoba._none')
@else
<section class="card"><x-list-tools :rows="$groups" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table">
    <thead><tr><th>Group</th><th class="text-right">Members</th><th class="text-right">Shares</th><th class="text-right">Loan fund</th><th class="text-right">Social fund</th><th class="text-right">Members owe</th><th>Last meeting</th><th>Cycle</th><th></th></tr></thead>
    <tbody>
        @forelse($groups as $group)
            <tr>
                <td><a href="{{ route('vicoba.show', $group) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $group->name }}</a><span class="block text-xs text-gray-500">{{ $group->code }}{{ $group->branch ? ', '.$group->branch->name : '' }}</span></td>
                <td class="text-right tabular-nums">{{ number_format($group->members_count) }}</td><td class="text-right tabular-nums">{{ number_format($group->shares_total) }}</td>
                <td class="text-right tabular-nums">{{ number_format($group->loan_fund) }}</td><td class="text-right tabular-nums">{{ number_format($group->social_fund) }}</td><td class="text-right tabular-nums">{{ number_format($group->owed_total) }}</td>
                <td>{{ $group->last_meeting ? \Carbon\CarbonImmutable::parse($group->last_meeting)->format('d M Y') : 'None yet' }}</td>
                <td><span class="badge badge-{{ $group->cycle_status === 'Active' ? 'green' : 'amber' }}">{{ $group->cycle_status === 'Active' ? 'Cycle '.$group->cycle_number : 'Shared out' }}</span></td>
                <td class="text-right"><a href="{{ route('vicoba.group.certificate', $group) }}" data-look="pdf" data-look-url="{{ route('vicoba.group.certificate', [$group, 'view' => 'pdf']) }}" data-look-name="Certificate of {{ $group->name }}" class="kade-icon-btn kade-icon-btn-brand" title="Certificate of the group" aria-label="Certificate of {{ $group->name }}"><i class="ph ph-seal-check"></i></a></td>
            </tr>
        @empty
            <tr><td colspan="9" class="text-center py-8 text-gray-500">No group matches “{{ request('q') }}”.</td></tr>
        @endforelse
    </tbody>
</table></div>@if($groups->hasPages())<div class="px-5 py-4">{{ $groups->links() }}</div>@endif</section>
@endif
@endsection
