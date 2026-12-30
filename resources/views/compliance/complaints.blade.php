@extends('layouts.app')

@section('title', 'Complaints - FedhaDesk')

@section('content')
@php $late = $open->filter(fn ($complaint) => $complaint->isLate()); @endphp
@include('partials.module-tabs', ['module' => 'compliance'])

<x-page-head title="Complaints" :subtitle="$insurer ? 'Every complaint, who answered it and when' : 'The Bank of Tanzania expects an answer within 14 days'">
    <x-slot:actions>
        <a href="{{ route('compliance.complaints', ['view' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addComplaint')"><i class="ph ph-plus"></i> Register complaint</button>
    </x-slot:actions>
</x-page-head>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-chats" label="Open" :value="number_format($open->count())" :hint2="\App\Support\Money::share($open->count(), $complaints->count(), 'of all complaints')" />
    <x-stat-card icon="ph-warning" label="Past 14 days" :value="number_format($late->count())" hint2="Still without an answer" />
    <x-stat-card icon="ph-check-circle" label="Answered" :value="number_format($complaints->count() - $open->count())" :hint2="\App\Support\Money::share($complaints->count() - $open->count(), $complaints->count(), 'of all complaints')" />
    <x-stat-card icon="ph-timer" label="Days to answer" :value="$daysToAnswer === null ? '—' : round($daysToAnswer, 1)" hint2="On average" />
</div>

<section class="card">
    <div class="overflow-x-auto">
        <table class="kade-table">
            <thead><tr><th>Received</th><th>Complainant</th><th>Complaint</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @forelse($complaints as $complaint)
                    <tr>
                        <td class="whitespace-nowrap">{{ $complaint->received_at->format('d M Y') }}
                            @if($complaint->isOpen())<span class="block text-xs {{ $complaint->isLate() ? 'text-red-700' : 'text-gray-600' }}">Answer by {{ $complaint->answerBy()->format('d M') }}</span>@endif</td>
                        <td class="whitespace-nowrap"><span class="font-medium">{{ $complaint->complainant_name }}</span><span class="block text-xs text-gray-600">{{ $complaint->contact ?: $complaint->channel }}</span></td>
                        <td class="min-w-64">{{ $complaint->description }}<span class="block text-xs text-gray-600">{{ implode(', ', array_filter([$complaint->category, $complaint->priority ? $complaint->priority.' priority' : null])) }}</span>
                            @if($complaint->response)<span class="block mt-1 text-sm text-gray-700"><strong>Answer:</strong> {{ $complaint->response }}</span>@endif</td>
                        <td class="whitespace-nowrap"><span class="badge badge-{{ $complaint->isLate() ? 'red' : (['Open' => 'amber', 'In_Progress' => 'blue'][$complaint->status] ?? 'green') }}">{{ str_replace('_', ' ', $complaint->status) }}</span>
                            @if($complaint->resolved_at)<span class="block text-xs text-gray-600 mt-1">{{ $complaint->resolved_at->format('d M Y') }}, {{ $complaint->resolver?->name }}</span>@endif</td>
                        <td class="text-right whitespace-nowrap">
                            @if($complaint->isOpen())
                                @if($complaint->status === 'Open')
                                    <form method="POST" action="{{ route('compliance.complaint_resolve', $complaint) }}" class="inline">@csrf<input type="hidden" name="status" value="In_Progress"><button class="kade-btn kade-btn-outline kade-btn-xs">Start</button></form>
                                @endif
                                <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="answerComplaint(@js(route('compliance.complaint_resolve', $complaint)), @js($complaint->complainant_name))">Answer</button>
                                <x-record-actions kind="complaint" :record="$complaint" />
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5"><x-empty icon="ph-chats" title="No complaints" subtitle="Register each one, however it arrives." /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<x-modal id="addComplaint" icon="ph-chats" title="Register complaint" size="lg">
    <form method="POST" action="{{ route('compliance.complaint_store') }}" class="space-y-4">
        @csrf
        <div class="grid sm:grid-cols-2 gap-4">
            <x-field label="Name" name="complainant_name" required><x-form.input id="complainant_name" name="complainant_name" value="{{ old('complainant_name') }}" required /></x-field>
            <x-field label="Phone or email" name="contact"><x-form.input id="contact" name="contact" maxlength="120" value="{{ old('contact') }}" /></x-field>
            @if($clients->isNotEmpty())<div class="sm:col-span-2"><x-field label="Client, if they are one" name="client_id"><x-form.select id="client_id" name="client_id"><option value="">Not a client</option>@foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach</x-form.select></x-field></div>@endif
            <x-field label="Received on" name="received_at" required><x-form.input type="date" id="received_at" name="received_at" max="{{ today()->toDateString() }}" value="{{ old('received_at', today()->toDateString()) }}" required /></x-field>
            <x-field label="How it came" name="channel"><x-form.select id="channel" name="channel">@foreach(['Walk-in', 'Phone', 'Email', 'Letter'] as $option)<option @selected(old('channel') === $option)>{{ $option }}</option>@endforeach</x-form.select></x-field>
            <x-field label="About" name="category"><x-form.select id="category" name="category">@foreach($insurer ? ['Claim', 'Premium', 'Policy', 'Agent or broker', 'Staff', 'Other'] : ['Loan', 'Savings', 'Charges', 'Staff', 'Other'] as $option)<option @selected(old('category') === $option)>{{ $option }}</option>@endforeach</x-form.select></x-field>
            <x-field label="Priority" name="priority"><x-form.select id="priority" name="priority">@foreach(['Normal', 'High', 'Low'] as $option)<option @selected(old('priority') === $option)>{{ $option }}</option>@endforeach</x-form.select></x-field>
            <div class="sm:col-span-2"><x-field label="What happened" name="description" required><x-form.textarea id="description" name="description" rows="3" required>{{ old('description') }}</x-form.textarea></x-field></div>
        </div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('addComplaint')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Register</button></div>
    </form>
</x-modal>

<x-modal id="answerComplaint" icon="ph-chat-text" title="Answer complaint">
    <form method="POST" class="space-y-4">
        @csrf <input type="hidden" name="status" value="Resolved">
        <p class="text-sm font-medium" data-name></p>
        <x-field label="What was decided and told to them" name="response" required><x-form.textarea id="response" name="response" rows="4" maxlength="2000" required></x-form.textarea></x-field>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('answerComplaint')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Mark as resolved</button></div>
    </form>
</x-modal>
@push('scripts')
<script>
    function answerComplaint(url, name) {
        const form = document.querySelector('#answerComplaint form');
        form.action = url;
        form.querySelector('[data-name]').textContent = name;
        openModal('answerComplaint');
    }
    @if($errors->any() && old('complainant_name')) openModal('addComplaint'); @endif
</script>
@endpush
@endsection
