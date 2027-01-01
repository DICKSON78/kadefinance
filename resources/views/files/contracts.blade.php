@extends('layouts.app')
@section('title', 'Contracts - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="Contracts" subtitle="Contracts, licences, leases and everything else with a last day"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newFile')"><i class="ph ph-file-plus"></i> Put a contract in</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['running' => 'In force', 'soon' => 'End soon', 'ended' => 'Ended'] + ($seesStaff ? ['staff' => 'Of employees'] : []) as $key => $name)<a href="{{ route('files.contracts', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $name }}</a>@endforeach</div>
@if($staffRows)
<section class="card"><x-list-tools :rows="$staffRows" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Employee</th><th>Kind</th><th>Began</th><th>Ends</th><th>Contract on file</th><th></th></tr></thead><tbody>
    @forelse($staffRows as $one)<tr><td><x-person :of="$one" :href="route('hr.staff.show', $one)" :sub="$one->designation" /></td><td>{{ $one->employment_type ?: '–' }}</td><td class="whitespace-nowrap">{{ $one->joining_date?->format('d M Y') ?? '–' }}</td>
        <td class="whitespace-nowrap">{{ $one->contract_ends_on?->format('d M Y') ?? 'No last day' }}@if($one->contract_ends_on?->lte(today()->addDays(\App\Models\OfficeFile::SOON))) <span class="badge badge-{{ $one->contract_ends_on->lt(today()) ? 'red' : 'amber' }}">{{ $one->contract_ends_on->lt(today()) ? 'Out of date' : 'Ends soon' }}</span>@endif</td>
        <td>@if($one->contracts)<span class="badge badge-green">{{ $one->contracts }} on file</span>@else<span class="badge badge-red">Missing</span>@endif</td><td class="text-right"><a href="{{ route('hr.staff.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a></td></tr>
    @empty<tr><td colspan="6"><x-empty icon="ph-identification-badge" title="No employee is registered" subtitle="Employees are registered under HR & Staff." /></td></tr>@endforelse</tbody></table></div>@if($staffRows->hasPages())<div class="px-5 py-4">{{ $staffRows->links() }}</div>@endif</section>
@else @include('files._table', ['emptyTitle' => ['running' => 'No contract is in force', 'soon' => 'Nothing ends soon', 'ended' => 'Nothing has ended'][$show], 'emptyText' => 'What you put in with a last day shows here, and you are told before it ends.'])@endif
@include('files._new', ['cabinet' => null, 'kindNow' => 'contract'])
@endsection
