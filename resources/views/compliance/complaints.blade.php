@extends('layouts.app')
@section('title', 'Complaints - FedhaDesk')
@section('content')
@php use App\Models\Complaint; $answered = $total - $open; @endphp
@include('partials.module-tabs', ['module' => 'compliance'])
<x-page-head title="Complaints" :subtitle="$insurer ? 'Every complaint, who answered it and when' : 'Each kind has its own time to answer, from 6 hours to 14 days'"><x-slot:actions>
    <button type="button" class="kade-btn kade-btn-outline" onclick="openModal('papers')"><i class="ph ph-files"></i> Papers</button>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addComplaint')"><i class="ph ph-plus"></i> Register complaint</button>
</x-slot:actions></x-page-head>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-4">
    <x-stat-card icon="ph-chats" label="Open" :value="number_format($open)" :hint2="\App\Support\Money::share($open, $total, 'of all complaints')" />
    <x-stat-card icon="ph-warning" label="Past the time" :value="number_format($late)" hint2="Still without an answer" />
    <x-stat-card icon="ph-check-circle" label="Answered" :value="number_format($answered)" :hint2="\App\Support\Money::share($answered, $total, 'of all complaints')" />
    <x-stat-card icon="ph-timer" label="Days to answer" :value="$daysToAnswer === null ? '—' : round($daysToAnswer, 1)" hint2="On average" />
</div>
@if($reportWaits)<div class="notice notice-{{ today()->gt($reportDue) ? 'danger' : 'info' }} mb-4 flex flex-wrap items-center justify-between gap-3"><span><strong>Complaints of {{ $reportMonth->format('F Y') }}</strong> go to the Bank of Tanzania by {{ $reportDue->format('d M Y') }}, also when there were none.</span>
    <span class="flex gap-2"><a href="{{ route('compliance.complaint_report') }}" class="kade-btn kade-btn-outline kade-btn-sm" data-look="page" data-look-url="{{ route('compliance.complaint_report') }}" data-look-name="Form 2, {{ $reportMonth->format('F Y') }}">Open Form 2</a><button type="button" class="kade-btn kade-btn-primary kade-btn-sm" onclick="openModal('monthSent')">Mark as sent</button></span></div>@endif
<div class="flex gap-2 mb-4 overflow-x-auto pb-1">@foreach(['all' => 'All', 'open' => 'Open', 'late' => 'Past the time', 'answered' => 'Answered'] as $value => $label)<a href="{{ route('compliance.complaints', array_filter(['show' => $value === 'all' ? null : $value])) }}" class="kade-chip shrink-0 !px-4 !py-2 !text-sm {{ $show === $value ? 'active' : '' }}">{{ $label }}</a>@endforeach</div>
<section class="card">
    <x-list-tools :rows="$complaints" placeholder="Number, name or words" />
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Complaint</th><th>From</th><th>What happened</th><th>Looks into it</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($complaints as $one)<tr>
        <td class="whitespace-nowrap"><a href="{{ route('compliance.complaints.show', $one) }}" class="font-semibold hover:underline">{{ $one->number }}</a><span class="block text-xs text-gray-600">{{ $one->received_at->format('d M Y') }}</span></td>
        <td><x-person :of="$one->client" :sub="$one->contact" :empty="$one->complainant_name" /></td>
        <td class="min-w-64">{{ \Illuminate\Support\Str::limit($one->description, 110) }}<span class="block text-xs text-gray-600">{{ $one->category }}{{ $one->channel ? ', '.$one->channel : '' }}</span>@if($one->response)<span class="block mt-1 text-sm text-gray-700"><strong>Answer:</strong> {{ \Illuminate\Support\Str::limit($one->response, 110) }}</span>@endif</td>
        <td class="whitespace-nowrap">{{ $one->assignee?->name ?? 'Nobody yet' }}</td>
        <td class="whitespace-nowrap">@include('compliance.partials.complaint_status', ['complaint' => $one])</td>
        <td class="text-right whitespace-nowrap"><a href="{{ route('compliance.complaints.show', $one) }}" class="kade-btn kade-btn-outline kade-btn-xs">Open</a> @if($one->isOpen())<x-record-actions kind="complaint" :record="$one" />@endif</td>
    </tr>@empty<tr><td colspan="6"><x-empty icon="ph-chats" title="No complaints" subtitle="Register each one, however it arrives." /></td></tr>@endforelse
    </tbody></table></div>
    @if($complaints->hasPages())<div class="p-4">{{ $complaints->links() }}</div>@endif
</section>

<x-modal id="addComplaint" icon="ph-chats" title="Register complaint" size="lg"><form method="POST" action="{{ route('compliance.complaint_store') }}" class="space-y-4">@csrf
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Name" name="complainant_name" required><x-form.input id="complainant_name" name="complainant_name" value="{{ old('complainant_name') }}" required /></x-field>
        <x-field label="Phone or email" name="contact" hint="The number of the complaint is sent to this phone"><x-form.input id="contact" name="contact" maxlength="120" value="{{ old('contact') }}" /></x-field>
        @if($clients->isNotEmpty())<div class="sm:col-span-2"><x-field label="Client, if they are one" name="client_id"><x-form.select id="client_id" name="client_id"><option value="">Not a client</option>@foreach($clients as $client)<option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->full_name }}, {{ $client->client_no }}</option>@endforeach</x-form.select></x-field></div>@endif
        <x-field label="About" name="category" required><x-form.select id="category" name="category" required>@foreach($categories as $option)<option value="{{ $option }}" @selected(old('category') === $option)>{{ $option }}, {{ Complaint::timeInWords($option) }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Received" name="received_at" required :error="$errors->first('received_at')"><x-form.input type="datetime-local" id="received_at" name="received_at" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('received_at', now()->format('Y-m-d\TH:i')) }}" required /></x-field>
        <x-field label="How it came" name="channel"><x-form.select id="channel" name="channel">@foreach(array_slice(Complaint::CHANNELS, 0, 4) as $option)<option @selected(old('channel') === $option)>{{ $option }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Money it is about (TZS)" name="amount"><x-form.input type="number" step="any" min="0" id="amount" name="amount" value="{{ old('amount') }}" /></x-field>
        <x-field label="Worker it is about" name="about_user_id" hint="They cannot look into it"><x-form.select id="about_user_id" name="about_user_id"><option value="">Nobody</option>@foreach($staff as $one)<option value="{{ $one->id }}" @selected(old('about_user_id') == $one->id)>{{ $one->name }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Priority" name="priority"><x-form.select id="priority" name="priority">@foreach(['Normal', 'High', 'Low'] as $option)<option @selected(old('priority') === $option)>{{ $option }}</option>@endforeach</x-form.select></x-field>
        <div class="sm:col-span-2"><x-field label="What happened" name="description" required><x-form.textarea id="description" name="description" rows="3" required>{{ old('description') }}</x-form.textarea></x-field></div>
    </div>@include('insurer._buttons', ['modal' => 'addComplaint', 'label' => 'Register'])</form></x-modal>

<x-modal id="papers" icon="ph-files" title="Papers"><ul class="space-y-2">
    @foreach(['sw' => 'Poster for the office, Kiswahili', 'en' => 'Poster for the office, English'] as $lang => $label)<li><a class="soft-row" href="{{ route('compliance.complaint_poster', ['lang' => $lang]) }}" data-look="page" data-look-url="{{ route('compliance.complaint_poster', ['lang' => $lang]) }}" data-look-name="{{ $label }}"><span>{{ $label }}</span><i class="ph ph-file-pdf"></i></a></li>@endforeach
    <li><a class="soft-row" href="{{ route('compliance.complaints', ['view' => 'csv']) }}"><span>Whole register</span><i class="ph ph-file-csv"></i></a></li></ul>
    @if(! $insurer)<form method="GET" action="{{ route('compliance.complaint_report') }}" target="_blank" class="flex flex-wrap items-end gap-3 mt-4"><div class="flex-1 min-w-40"><label class="form-label" for="report_month">Form 2 of a month</label><x-form.input type="month" id="report_month" name="month" max="{{ now()->format('Y-m') }}" value="{{ $reportMonth->format('Y-m') }}" /></div><button type="submit" class="kade-btn kade-btn-outline">PDF</button><button type="submit" name="view" value="csv" class="kade-btn kade-btn-outline">CSV</button></form>@endif
</x-modal>
@if($reportWaits)<x-modal id="monthSent" icon="ph-paper-plane-tilt" title="Sent to the Bank" :subtitle="$reportMonth->format('F Y')"><form method="POST" action="{{ route('compliance.complaint_report.sent') }}" class="space-y-4">@csrf<input type="hidden" name="month" value="{{ $reportMonth->format('Y-m') }}">
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="Sent on" name="sent_on" required><x-form.input type="date" id="sent_on" name="sent_on" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field><x-field label="Reference" name="reference"><x-form.input id="reference" name="reference" maxlength="120" /></x-field></div>
    @include('insurer._buttons', ['modal' => 'monthSent', 'label' => 'Save'])</form></x-modal>@endif
@if($errors->any() && old('complainant_name'))<script>document.addEventListener('DOMContentLoaded', () => openModal('addComplaint'));</script>@endif
@endsection
