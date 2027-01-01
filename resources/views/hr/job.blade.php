@extends('layouts.app')

@section('title', $opening->title.' - FedhaDesk')

@section('content')
@php $tones = \App\Models\JobApplicant::STAGES; @endphp
@include('partials.module-tabs', ['module' => 'hr'])
<div x-data="{ row: {}, open(row) { this.row = row; openModal('moveOn'); } }">
<x-page-head :title="e($opening->title)" :subtitle="e(implode(', ', array_filter([$opening->department, $opening->branch?->name, $opening->places.' needed', $opening->closes_on ? 'closes '.$opening->closes_on->format('d M Y') : null])))" :backUrl="route('hr.jobs')">
    <x-slot:actions>
        <form method="POST" action="{{ route('hr.jobs.toggle', $opening) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline">{{ $opening->status === 'Open' ? 'Close it' : 'Open again' }}</button></form>
        <x-record-actions kind="job" :record="$opening" :labels="true" />
        @if($opening->status === 'Open')<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addApplicant')"><i class="ph ph-user-plus"></i> Add applicant</button>@endif
    </x-slot:actions>
</x-page-head>

<x-stat-cards :cards="[
    ['ph-users-three', 'Applied', number_format($opening->applicants->count()), number_format($stages['Applied'] ?? 0).' not looked at yet'],
    ['ph-funnel', 'Shortlisted', number_format($stages['Shortlisted'] ?? 0), number_format($stages['Not taken'] ?? 0).' not taken'],
    ['ph-chats-circle', 'In interviews', number_format($stages['Interview'] ?? 0), number_format($stages['Offer'] ?? 0).' with an offer'],
    ['ph-user-check', 'Hired', number_format($stages['Hired'] ?? 0), 'Of '.$opening->places.' needed'],
]" />

@if($opening->description)<x-section icon="ph-clipboard-text" title="Work and what is asked for" class="mb-4"><p class="text-sm whitespace-pre-line">{{ $opening->description }}</p></x-section>@endif

<section class="card">
    <div class="card-header"><h2 class="font-semibold">Applicants</h2></div>
    <div class="overflow-x-auto"><table class="kade-table">
        <thead><tr><th>Name</th><th>Phone</th><th>Papers</th><th class="text-right">Mark</th><th>Interview</th><th>Stage</th><th></th></tr></thead>
        <tbody>@forelse($opening->applicants as $one)
            <tr><td><x-person :of="$one" :sub="$one->note" /></td><td class="whitespace-nowrap">{{ $one->phone ?? '—' }}<span class="block text-xs text-gray-600">{{ $one->email }}</span></td><td>@include('hr._receipt', ['claim' => $one])</td><td class="text-right tabular-nums">{{ $one->score }}</td><td class="whitespace-nowrap">{{ $one->interview_at?->format('d M Y, H:i') }}</td>
                <td><span class="badge badge-{{ $tones[$one->stage] ?? 'gray' }}">{{ $one->stage }}</span></td>
                <td><div class="flex justify-end gap-1.5">
                    @if($one->employee_id)<a href="{{ route('hr.staff.show', $one->employee_id) }}" class="kade-btn kade-btn-outline kade-btn-xs">Staff file</a>
                    @else
                        @if($one->stage === 'Offer')<a href="{{ route('hr.staff.create', ['applicant' => $one->id]) }}" class="kade-btn kade-btn-primary kade-btn-xs">Hire</a>@endif
                        <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="open(@js(['name' => $one->full_name, 'url' => route('hr.jobs.stage', $one), 'stage' => $one->stage, 'at' => $one->interview_at?->format('Y-m-d\TH:i'), 'score' => $one->score, 'note' => $one->note]))">Move on</button>
                        <x-record-actions kind="applicant" :record="$one" />
                    @endif</div></td></tr>
        @empty<tr><td colspan="7"><x-empty icon="ph-users-three" title="Nobody has applied yet" /></td></tr>@endforelse</tbody>
    </table></div>
</section>

<x-modal id="moveOn" icon="ph-arrow-right" title="Move on" size="lg">
    <form method="POST" :action="row.url" class="space-y-4">@csrf
        <p class="text-sm font-semibold" x-text="row.name"></p>
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Stage" name="m_stage" required><x-form.select id="m_stage" name="stage" x-model="row.stage" required>@foreach(\App\Support\HiringRules::stages() as $stage)<option>{{ $stage }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Mark of 100" name="m_score"><x-form.input type="number" id="m_score" name="score" min="0" max="100" ::value="row.score" /></x-field>
            <div class="sm:col-span-2" x-show="row.stage === 'Interview'"><x-field label="Day and hour of the interview" name="m_at" required><x-form.input type="datetime-local" id="m_at" name="interview_at" ::value="row.at" ::required="row.stage === 'Interview'" /></x-field></div>
            <div class="sm:col-span-2"><x-field label="Note" name="m_note"><x-form.textarea id="m_note" name="note" rows="2" maxlength="1000" x-text="row.note"></x-form.textarea></x-field></div>
        </div>
        @include('insurer._buttons', ['modal' => 'moveOn', 'label' => 'Save'])
    </form>
</x-modal>
</div>

<x-modal id="addApplicant" icon="ph-user-plus" title="Add applicant" size="lg">
    <form method="POST" action="{{ route('hr.jobs.applicant', $opening) }}" enctype="multipart/form-data" class="space-y-4">@csrf
        @include('hr._hiring_fields', ['prefix' => 'a', 'fields' => \App\Support\HiringRules::applicant()])
        <x-field label="Curriculum vitae" name="a_file"><x-form.input type="file" id="a_file" name="file" accept=".pdf,.jpg,.jpeg,.png,.webp" /></x-field>
        @include('insurer._buttons', ['modal' => 'addApplicant', 'label' => 'Add'])
    </form>
</x-modal>
@endsection
