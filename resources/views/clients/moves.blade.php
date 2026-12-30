@extends('layouts.app')
@section('title', 'Moves - FedhaDesk')
@section('content')
@php $user = auth()->user(); $may = $user->can('loans.reassign'); @endphp
<x-page-head title="Moves" subtitle="Take a client to another branch, or give loans to another officer">
    <x-slot:actions>
        @if($may)<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('fromOfficer')"><i class="ph ph-user-switch"></i> Give loans to another officer</button>@endif
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('moveClient')"><i class="ph ph-arrows-left-right"></i> Move a client</button>
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="$cards" />

@if($from)
<form method="POST" action="{{ route('clients.moves.loans') }}" class="card mb-4" x-data="{ all: true }">@csrf
    <div class="card-header"><h2 class="font-semibold">Loans of {{ $officers->firstWhere('id', $from)?->name ?? $loans->first()?->loanOfficer?->name }}</h2>@if($loans->isNotEmpty())<label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="all" @change="$root.querySelectorAll('[name=\'loans[]\']').forEach(box => box.checked = all)"> All</label>@endif</div>
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th></th><th>Loan</th><th>Borrower</th><th>Status</th><th class="text-right">Days late</th></tr></thead><tbody>
        @forelse($loans as $loan)<tr><td><input type="checkbox" name="loans[]" value="{{ $loan->id }}" checked aria-label="{{ $loan->loan_no }}"></td><td class="font-medium">{{ $loan->loan_no }}</td><td>{{ $loan->client?->full_name }}</td><td>{{ str_replace('_', ' ', $loan->status) }}</td><td class="text-right tabular-nums">{{ $loan->days_overdue ?: '' }}</td></tr>
        @empty<tr><td colspan="5"><x-empty icon="ph-money-wavy" title="No loans" subtitle="This officer looks after no open loan." /></td></tr>@endforelse
    </tbody></table></div>
    @if($loans->isNotEmpty())
    <div class="p-5 grid sm:grid-cols-[1fr_1fr_auto] gap-3 items-end border-t border-[#EDF0F9]">
        <x-field label="New officer" name="to_id" required :error="$errors->first('to_id')"><x-form.select id="to_id" name="to_id" required><option value="">Choose</option>@foreach($officers->where('id', '!=', $from) as $officer)<option value="{{ $officer->id }}">{{ $officer->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Reason" name="reason"><x-form.input id="reassign_reason" name="reason" maxlength="255" /></x-field>
        <button type="submit" class="kade-btn kade-btn-primary">Give the loans</button>
    </div>
    @endif
</form>
@endif

@if($waiting->isNotEmpty())
<section class="card mb-4"><div class="card-header"><h2 class="font-semibold">Waiting for an answer</h2></div>
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>From</th><th>To</th><th>Asked by</th><th>Reason</th><th></th></tr></thead><tbody>
        @foreach($waiting as $move)<tr>
            <td><span class="font-medium">{{ $move->client?->full_name }}</span><span class="block text-xs text-gray-600">{{ $move->client?->client_no }}</span></td><td>{{ $move->fromBranch?->name ?? 'No branch' }}</td><td>{{ $move->toBranch->name }}</td>
            <td>{{ $move->asker?->name }}<span class="block text-xs text-gray-600">{{ $move->created_at->format('d M Y') }}</span></td><td>{{ $move->reason }}</td>
            <td><div class="flex justify-end gap-2">
                @if($move->mayAnswer)<form method="POST" action="{{ route('clients.moves.accept', $move) }}" data-confirm="Take {{ $move->client?->full_name }} with all loans and savings?">@csrf<button class="kade-btn kade-btn-primary kade-btn-xs">Accept</button></form>@endif
                @if($move->mayAnswer || $move->asked_by === $user->id)<form method="POST" action="{{ route('clients.moves.refuse', $move) }}" data-confirm="{{ $move->asked_by === $user->id ? 'Take the request back?' : 'Refuse this move?' }}">@csrf<button class="kade-btn kade-btn-outline kade-btn-xs">{{ $move->asked_by === $user->id ? 'Take back' : 'Refuse' }}</button></form>@endif
            </div></td></tr>@endforeach
    </tbody></table></div></section>
@endif

<div class="grid {{ $may ? 'xl:grid-cols-2' : '' }} gap-4 items-start">
<section class="card"><div class="card-header"><h2 class="font-semibold">Clients who moved</h2></div>
    <x-list-tools :rows="$done" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Client</th><th>From</th><th>To</th><th>Answer</th></tr></thead><tbody>
        @forelse($done as $move)<tr><td class="font-medium">{{ $move->client?->full_name }}</td><td>{{ $move->fromBranch?->name ?? 'No branch' }}</td><td>{{ $move->toBranch->name }}</td>
            <td><span class="badge badge-{{ $move->status === 'Accepted' ? 'green' : 'gray' }}">{{ ['Accepted' => 'Moved', 'Refused' => 'Refused', 'Taken_Back' => 'Taken back'][$move->status] }}</span><span class="block text-xs text-gray-600 mt-1">{{ $move->decider?->name }}, {{ $move->decided_at?->format('d M Y') }}</span></td></tr>
        @empty<tr><td colspan="4"><x-empty icon="ph-arrows-left-right" title="Nobody moved yet" subtitle="Loans, savings and their books go with the client." /></td></tr>@endforelse
    </tbody></table></div>@if($done->hasPages())<div class="p-4">{{ $done->links() }}</div>@endif</section>
@if($may)
<section class="card"><div class="card-header"><h2 class="font-semibold">Loans that changed officer</h2></div>
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Loan</th><th>From</th><th>To</th><th>Date</th></tr></thead><tbody>
        @forelse($changes as $change)<tr><td><a class="font-medium text-[#4E5186] hover:underline" href="{{ route('loans.show', $change->loan) }}">{{ $change->loan?->loan_no }}</a><span class="block text-xs text-gray-600">{{ $change->loan?->client?->full_name }}</span></td><td>{{ $change->from?->name ?? 'Nobody' }}</td><td>{{ $change->to?->name }}</td><td>{{ $change->changed_on->format('d M Y') }}</td></tr>
        @empty<tr><td colspan="4"><x-empty icon="ph-user-switch" title="No loan changed officer" /></td></tr>@endforelse
    </tbody></table></div></section>
@endif
</div>

<x-modal id="moveClient" icon="ph-arrows-left-right" title="Move a client" subtitle="Loans, savings and deposits go along"><form method="POST" action="{{ route('clients.moves.store') }}" class="space-y-4">@csrf
    <x-field label="Client number" name="client_no" required :error="$errors->first('client_no')"><x-form.input id="client_no" name="client_no" value="{{ old('client_no', $client?->client_no) }}" placeholder="CUS-..." required /></x-field>
    <x-field label="To branch" name="to_branch_id" required :error="$errors->first('to_branch_id')"><x-form.select id="to_branch_id" name="to_branch_id" required><option value="">Choose</option>@foreach($branches as $branch)@continue($branch->id === $client?->branch_id)<option value="{{ $branch->id }}" @selected(old('to_branch_id') == $branch->id)>{{ $branch->name }}</option>@endforeach</x-form.select></x-field>
    <x-field label="New loan officer" name="to_officer_id" hint="Empty keeps the officers as they are"><x-form.select id="to_officer_id" name="to_officer_id"><option value="">Keep</option>@foreach($officers as $officer)<option value="{{ $officer->id }}" @selected(old('to_officer_id') == $officer->id)>{{ $officer->name }}</option>@endforeach</x-form.select></x-field>
    <x-field label="Reason" name="reason"><x-form.input id="move_reason" name="reason" value="{{ old('reason') }}" maxlength="255" /></x-field>
    @include('insurer._buttons', ['modal' => 'moveClient', 'label' => $user->isAdministrator() ? 'Move' : 'Ask the branch'])</form></x-modal>
@if($may)<x-modal id="fromOfficer" icon="ph-user-switch" title="Give loans to another officer"><form data-manual method="GET" action="{{ route('clients.moves') }}" class="space-y-4">
    <x-field label="Whose loans" name="from" required><x-form.select id="from" name="from" required><option value="">Choose</option>@foreach($officers as $officer)<option value="{{ $officer->id }}">{{ $officer->name }}</option>@endforeach</x-form.select></x-field>
    @include('insurer._buttons', ['modal' => 'fromOfficer', 'label' => 'Show the loans'])</form></x-modal>@endif
@if($client || $errors->hasAny(['client_no', 'to_branch_id']))<script>document.addEventListener('DOMContentLoaded', () => openModal('moveClient'))</script>@endif
@endsection
