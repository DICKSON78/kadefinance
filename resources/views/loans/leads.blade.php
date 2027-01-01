@extends('layouts.app')
@section('title', 'Leads - FedhaDesk')
@section('content')
@php $tones = ['New' => 'blue', 'Talking' => 'amber', 'Applied' => 'green', 'Lost' => 'gray']; @endphp
<x-page-head title="Leads" subtitle="People who may borrow, from the first call to the application"><x-slot:actions><button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newLead')"><i class="ph ph-plus"></i> New lead</button></x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
    <x-stat-card icon="ph-user-focus" label="Open" :value="number_format($open)" hint2="Still being talked to" />
    <x-stat-card icon="ph-phone-call" label="To call today" :value="number_format($due)" hint2="Calls whose day has come" />
    <x-stat-card icon="ph-user-plus" label="New this month" :value="number_format($new)" :hint2="today()->format('F Y')" />
    <x-stat-card icon="ph-trophy" label="Became applications, last 12 months" :value="$won === null ? '—' : $won.'%'" hint2="Of those who decided" />
</div>
<form method="GET" class="filter-bar flex flex-wrap items-end gap-3">
    <x-field label="Search" name="search"><x-form.input id="search" name="search" value="{{ request('search') }}" placeholder="Name or phone" /></x-field>
    <x-field label="Status" name="status"><x-form.select id="status" name="status"><option value="open">Open</option>@foreach(\App\Models\Lead::STATUSES as $value => $label)<option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>@endforeach<option value="all" @selected($status === 'all')>All</option></x-form.select></x-field>
    <label class="flex items-center gap-2 text-sm pb-2.5"><input type="checkbox" name="mine" value="1" @checked(request()->boolean('mine'))> Only mine</label>
    <button type="submit" class="kade-btn kade-btn-outline">Show</button>
</form>
<section class="card"><x-list-tools :rows="$leads" /><div class="overflow-x-auto [&_td]:whitespace-nowrap"><table class="kade-table"><thead><tr><th data-mark="person">Name</th><th>Phone</th><th>Loan wanted</th><th class="text-right">Amount</th><th>Came by</th><th>Followed by</th><th>Talk again</th><th></th></tr></thead><tbody>
    @forelse($leads as $lead)<tr><td><x-person :of="$lead" :href="route('leads.show', $lead)" :sub="'Since '.$lead->created_at->format('d M Y')" /></td><td>{{ $lead->phone }}</td><td>{{ $lead->product?->name ?? '—' }}</td><td class="text-right tabular-nums">{{ $lead->amount ? number_format($lead->amount) : '—' }}</td><td>{{ $lead->originator?->name ?? \App\Models\Lead::SOURCES[$lead->source] }}</td><td><x-person :of="$lead->officer" empty="Nobody yet" /></td>
        <td class="{{ $lead->isOpen() && $lead->follow_up_on?->lte(today()) ? 'text-red-700 font-medium' : '' }}">{{ $lead->follow_up_on?->format('d M Y') ?? '—' }}</td><td><span class="badge badge-{{ $tones[$lead->status] }}">{{ $lead->status }}</span></td></tr>
    @empty<tr><td colspan="8"><x-empty icon="ph-user-focus" title="No leads here" subtitle="Write down everybody who asks about a loan, so nobody is forgotten." /></td></tr>@endforelse
</tbody></table></div></section>
<div class="mt-4">{{ $leads->links() }}</div>
<x-modal id="newLead" icon="ph-user-focus" title="New lead" size="lg"><form method="POST" action="{{ route('leads.store') }}" class="space-y-4">@csrf @include('loans._lead_fields', ['lead' => null]) @include('insurer._buttons', ['modal' => 'newLead', 'label' => 'Save'])</form></x-modal>
@if(request()->boolean('new'))@push('scripts')<script>addEventListener('load', () => openModal('newLead'));</script>@endpush @endif
@endsection
