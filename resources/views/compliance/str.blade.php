@extends('layouts.app')
@section('title', 'Suspicious transactions - FedhaDesk')
@section('content')
@php use App\Http\Controllers\FiuController; @endphp
@include('partials.module-tabs', ['module' => 'compliance'])
<x-page-head title="Suspicious transactions" subtitle="Filed with the FIU within 24 hours of the suspicion"><x-slot:actions>
    <a href="{{ route('compliance.str', ['view' => 'csv']) }}" class="kade-btn kade-btn-outline"><i class="ph ph-file-csv"></i> CSV</a>
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('addStr')"><i class="ph ph-plus"></i> Write one down</button>
</x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<section class="card">
    <x-list-tools :rows="$strs" placeholder="Number, name or reason" />
    <div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Number</th><th>Client</th><th>Why</th><th class="text-right">Amount (TZS)</th><th>Status</th><th></th></tr></thead><tbody>
    @forelse($strs as $one)<tr>
        <td class="whitespace-nowrap font-medium">{{ $one->reference_no }}<span class="block text-xs font-normal text-gray-600">{{ $one->transaction_date->format('d M Y') }}</span></td>
        <td><x-person :of="$one->client" :empty="$one->complainant_name ?? 'Unknown'" /></td>
        <td class="min-w-56">{{ FiuController::REASONS[$one->reason] ?? $one->reason }}<span class="block text-xs text-gray-600">{{ \Illuminate\Support\Str::limit((string) $one->description, 120) ?: (FiuController::CHANNELS[$one->channel] ?? $one->channel) }}</span></td>
        <td class="text-right font-semibold tabular-nums">{{ number_format((float) $one->amount, 2) }}</td>
        <td class="whitespace-nowrap">@if($one->status === 'Filed')<span class="badge badge-green">Filed</span><span class="block text-xs text-gray-600 mt-1">{{ $one->filed_at?->format('d M Y, H:i') }}{{ $one->filed_reference ? ', '.$one->filed_reference : '' }}</span>@else<span class="badge badge-{{ $one->isLate() ? 'red' : 'amber' }}">{{ $one->status === 'Logged' ? 'Not filed' : 'Being looked at' }}</span><span class="block text-xs mt-1 {{ $one->isLate() ? 'text-red-700' : 'text-gray-600' }}">File by {{ $one->fileBy()->format('d M, H:i') }}</span>@endif</td>
        <td class="text-right whitespace-nowrap">@if($one->status !== 'Filed')
            @if($one->status === 'Logged')<form method="POST" action="{{ route('compliance.str_status', $one) }}" class="inline">@csrf<input type="hidden" name="status" value="Under_Review"><button class="kade-btn kade-btn-outline kade-btn-xs">Look into it</button></form>@endif
            <button type="button" class="kade-btn kade-btn-primary kade-btn-xs" onclick="fileStr(@js(route('compliance.str_status', $one)), @js($one->reference_no))">Filed</button> <x-record-actions kind="str" :record="$one" />@endif</td>
    </tr>@empty<tr><td colspan="6"><x-empty icon="ph-eye" title="Nothing written down" subtitle="Write it down as soon as somebody is suspicious." /></td></tr>@endforelse
    </tbody></table></div>
    @if($strs->hasPages())<div class="p-4">{{ $strs->links() }}</div>@endif
</section>
<x-modal id="addStr" icon="ph-eye" title="Suspicious transaction" size="lg"><form method="POST" action="{{ route('compliance.str_store') }}" class="space-y-4">@csrf
    <div class="rounded-xl bg-[#FDF3E3] text-sm text-gray-800 p-3 flex gap-2"><i class="ph-fill ph-warning text-lg text-[#A8660F]"></i><span>Do not tell the client. The law forbids it.</span></div>
    <div class="grid sm:grid-cols-2 gap-4">
        <x-field label="Client" name="client_id"><x-form.select id="client_id" name="client_id"><option value="">Not a client</option>@foreach($clients as $one)<option value="{{ $one->id }}" @selected(old('client_id', $start['client_id'] ?? null) == $one->id)>{{ $one->full_name }}, {{ $one->client_no }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Name, if not a client" name="complainant_name"><x-form.input id="complainant_name" name="complainant_name" value="{{ old('complainant_name') }}" /></x-field>
        <x-field label="Day of the transaction" name="transaction_date" required :error="$errors->first('transaction_date')"><x-form.input type="date" id="transaction_date" name="transaction_date" max="{{ today()->toDateString() }}" value="{{ old('transaction_date', $start['transaction_date'] ?? today()->toDateString()) }}" required /></x-field>
        <x-field label="When you became suspicious" name="suspected_at" required :error="$errors->first('suspected_at')"><x-form.input type="datetime-local" id="suspected_at" name="suspected_at" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ old('suspected_at', now()->format('Y-m-d\TH:i')) }}" required /></x-field>
        <x-field label="Amount (TZS)" name="amount" required :error="$errors->first('amount')"><x-form.input type="number" step="any" min="0" id="amount" name="amount" value="{{ old('amount', $start['amount'] ?? '') }}" required /></x-field>
        <x-field label="How the money moved" name="channel"><x-form.select id="channel" name="channel">@foreach(FiuController::CHANNELS as $value => $label)<option value="{{ $value }}" @selected(old('channel', $start['channel'] ?? null) === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Why" name="reason" required><x-form.select id="reason" name="reason" required>@foreach(FiuController::REASONS as $value => $label)<option value="{{ $value }}" @selected(old('reason', $start['reason'] ?? null) === $value)>{{ $label }}</option>@endforeach</x-form.select></x-field>
        <x-field label="Account number" name="account_no"><x-form.input id="account_no" name="account_no" value="{{ old('account_no') }}" /></x-field>
        <div class="sm:col-span-2"><x-field label="What was seen" name="description"><x-form.textarea id="description" name="description" rows="3">{{ old('description') }}</x-form.textarea></x-field></div>
    </div>@include('insurer._buttons', ['modal' => 'addStr', 'label' => 'Save'])</form></x-modal>
<x-modal id="fileStr" icon="ph-paper-plane-tilt" title="Filed with the FIU"><form method="POST" class="space-y-4">@csrf<input type="hidden" name="status" value="Filed"><p class="text-sm font-medium" data-name></p>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="When" name="filed_at" required><x-form.input type="datetime-local" id="filed_at" name="filed_at" max="{{ now()->format('Y-m-d\TH:i') }}" value="{{ now()->format('Y-m-d\TH:i') }}" required /></x-field><x-field label="Number the FIU gave" name="filed_reference"><x-form.input id="filed_reference" name="filed_reference" maxlength="80" /></x-field></div>
    <p class="form-help">It locks after this.</p>@include('insurer._buttons', ['modal' => 'fileStr', 'label' => 'Save'])</form></x-modal>
@push('scripts')<script>
    function fileStr(url, name) { const form = document.querySelector('#fileStr form'); form.action = url; form.querySelector('[data-name]').textContent = name; openModal('fileStr'); }
    @if($start || ($errors->any() && old('transaction_date')))document.addEventListener('DOMContentLoaded', () => openModal('addStr'));@endif
</script>@endpush
@endsection
