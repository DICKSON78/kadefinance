@extends('layouts.app')
@section('title', $lead->full_name.' - FedhaDesk')
@section('content')
@php $tones = ['New' => 'blue', 'Talking' => 'amber', 'Applied' => 'green', 'Lost' => 'gray']; $isOpen = $lead->isOpen(); @endphp
<x-page-head :title="$lead->full_name" :subtitle="$lead->phone" back="Leads" :backUrl="route('leads.index')"><x-slot:actions>
    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('editLead')">Edit</button>
    @if($isOpen)
        <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('lose')">Not interested</button>
        @if($lead->client_id)@can('loans.apply')<a href="{{ route('loans.create', ['lead' => $lead->id]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-paper-plane-tilt"></i> Apply for the loan</a>@endcan
        @else<a href="{{ route('clients.create', ['lead' => $lead->id]) }}" class="kade-btn kade-btn-primary"><i class="ph ph-user-plus"></i> Register as client</a>@endif
    @elseif($lead->status === 'Lost')<form method="POST" action="{{ route('leads.reopen', $lead) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline">Open again</button></form>
    @endif
</x-slot:actions></x-page-head>
<x-hero :of="$lead" :title="$lead->full_name" over="Lead" :status="$lead->status" :tone="$tones[$lead->status] ?? 'gray'" :facts="[['ph-phone', $lead->phone], ['ph-package', $lead->product?->name], ['ph-calendar-blank', 'Came '.$lead->created_at->format('d M Y')]]" />
@foreach($known as $person)<div class="notice notice-warning mb-4 flex-wrap justify-between"><span><strong>{{ $person->full_name }}, {{ $person->client_no }}, has the same phone.</strong> Is it the same person?</span><form method="POST" action="{{ route('leads.link', $lead) }}">@csrf<input type="hidden" name="client_id" value="{{ $person->id }}"><button type="submit" class="kade-btn kade-btn-outline kade-btn-sm">Yes, the same</button></form></div>@endforeach
<div class="grid lg:grid-cols-3 gap-4 items-start [&>*]:min-w-0">
    <section class="card lg:col-span-2"><div class="card-header"><h2 class="font-semibold">What was said</h2></div><div class="card-body">
        @if($isOpen)<form method="POST" action="{{ route('leads.note', $lead) }}" class="space-y-4 mb-4">@csrf
            <x-field label="Note" name="note" required><x-form.textarea id="note" name="note" rows="3" maxlength="2000" required>{{ old('note') }}</x-form.textarea></x-field>
            <div class="flex flex-wrap items-end gap-3"><x-field label="Talk again on" name="again_on"><x-form.input type="date" id="again_on" name="follow_up_on" min="{{ today()->toDateString() }}" /></x-field><button type="submit" class="kade-btn kade-btn-primary">Save</button></div></form>@endif
        @forelse($lead->notes as $note)<div class="py-3 border-t border-gray-100 text-sm"><p class="whitespace-pre-line">{{ $note->note }}</p><p class="text-gray-600 mt-1">{{ $note->author?->name }}, {{ $note->created_at->format('d M Y H:i') }}</p></div>@empty<p class="text-sm text-gray-600">Nothing written yet.</p>@endforelse
    </div></section>
    <div class="space-y-4 min-w-0">
    @can('crm.use')<section class="card p-5"><div class="flex justify-between items-center gap-3"><h2 class="font-semibold">Tasks</h2>@if($isOpen)<button type="button" class="kade-btn kade-btn-outline kade-btn-sm" onclick="openModal('newTask')"><i class="ph ph-plus"></i> Task</button>@endif</div>
        @forelse($lead->tasks as $task)<p class="text-sm pt-3 {{ $task->isLate() ? 'text-red-700' : '' }}"><i class="ph {{ \App\Models\CrmTask::KINDS[$task->kind] }}"></i> {{ $task->title }}, {{ $task->due_on->format('d M') }}</p>@empty<p class="text-sm text-gray-600 pt-2">Nothing planned.</p>@endforelse</section>
    @if($isOpen)<section class="card p-5"><h2 class="font-semibold mb-3">Stage</h2><form method="POST" action="{{ route('crm.move', $lead) }}" class="flex gap-2">@csrf<div class="flex-1"><x-form.select name="stage" aria-label="Stage">@foreach($stages as $stage)<option value="{{ $stage->id }}" @selected(($lead->lead_stage_id ?? $stages->first()->id) === $stage->id)>{{ $stage->name }}</option>@endforeach</x-form.select></div><button type="submit" class="kade-btn kade-btn-outline">Move</button></form></section>@endif @endcan
    <x-section icon="ph-info" title="Details"><dl class="text-sm space-y-2">
        <div class="flex justify-between gap-3"><dt class="text-gray-600">Status</dt><dd><span class="badge badge-{{ $tones[$lead->status] }}">{{ $lead->status }}</span></dd></div>
        @foreach(array_filter(['Loan wanted' => $lead->product?->name, 'Amount' => $lead->amount ? 'TZS '.number_format($lead->amount) : null, 'Installments' => $lead->tenor, 'Purpose' => $lead->purpose, 'Email' => $lead->email, 'Came by' => \App\Models\Lead::SOURCES[$lead->source], 'Brought by' => $lead->originator?->name, 'Followed by' => $lead->officer?->name, 'Branch' => $lead->branch?->name, 'Talk again' => $lead->follow_up_on?->format('d M Y'), 'First came' => $lead->created_at->format('d M Y'), 'Why not' => $lead->lost_reason]) as $label => $value)<div class="flex justify-between gap-3"><dt class="text-gray-600">{{ $label }}</dt><dd class="font-medium text-right break-words min-w-0">{{ $value }}</dd></div>@endforeach
        @if($lead->client)<div class="flex justify-between gap-3"><dt class="text-gray-600">Client</dt><dd><a class="font-medium hover:underline" href="{{ route('clients.show', $lead->client) }}">{{ $lead->client->client_no }}</a></dd></div>@endif
        @if($lead->loan)<div class="flex justify-between gap-3"><dt class="text-gray-600">Application</dt><dd><a class="font-medium hover:underline" href="{{ route('loans.show', $lead->loan) }}">{{ $lead->loan->loan_no }}</a></dd></div>@endif
    </dl></x-section>
    </div>
</div>
@if($isOpen)@can('crm.use')@include('crm._task_modal', ['on' => $lead, 'field' => 'lead_id', 'officers' => $officers])@endcan @endif
<x-modal id="editLead" icon="ph-pencil-simple" title="Edit lead" size="lg"><form method="POST" action="{{ route('leads.update', $lead) }}" class="space-y-4">@csrf @method('PUT') @include('loans._lead_fields') @include('insurer._buttons', ['modal' => 'editLead', 'label' => 'Save'])</form></x-modal>
@if($isOpen)<x-modal id="lose" icon="ph-x-circle" title="Not interested"><form method="POST" action="{{ route('leads.lose', $lead) }}" class="space-y-4">@csrf<x-field label="Why" name="lost_reason" required><x-form.input id="lost_reason" name="lost_reason" maxlength="255" required /></x-field>@include('insurer._buttons', ['modal' => 'lose', 'label' => 'Close it'])</form></x-modal>@endif
@endsection
