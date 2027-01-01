@extends('layouts.app')
@section('title', $complaint->number.' - FedhaDesk')
@section('content')
@php use App\Models\Complaint; $letter = fn (string $lang): string => route('compliance.complaint_letter', [$complaint, 'lang' => $lang]); @endphp
<a href="{{ route('compliance.complaints') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-[#4E5186] hover:underline mb-3"><i class="ph ph-arrow-left"></i> Complaints</a>
<x-hero :of="$complaint->client" icon="ph-chats" :title="$complaint->complainant_name" :over="$complaint->number" :status="$complaint->isOpen() ? ($complaint->isLate() ? 'Past the time' : ($complaint->status === 'Open' ? 'New' : 'Being looked into')) : ($complaint->outcome ?? 'Answered')" :tone="$complaint->isOpen() ? ($complaint->isLate() ? 'red' : 'amber') : 'green'" :facts="[['ph-tag', $complaint->category], ['ph-phone', $complaint->contact ?: $complaint->client?->phone], ['ph-door-open', $complaint->channel], ['ph-calendar-blank', $complaint->received_at->format('d M Y, H:i')]]">
    @if($complaint->isOpen())
        @if(! $complaint->extended_at && ! $complaint->isLate())<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('moreTime')">More time</button>@endif
        <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('answer')"><i class="ph ph-chat-text"></i> Answer</button>
    @else
        @foreach(['sw' => 'Letter, Kiswahili', 'en' => 'Letter, English'] as $lang => $label)<a href="{{ $letter($lang) }}" class="kade-btn kade-btn-outline" data-look="page" data-look-url="{{ $letter($lang) }}" data-look-name="{{ $label }}"><i class="ph ph-file-pdf"></i> {{ $label }}</a>@endforeach
    @endif
</x-hero>
<div class="grid lg:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <div class="space-y-4 min-w-0">
        <section class="card p-5"><h2 class="font-semibold mb-2">What happened</h2><p class="text-sm text-gray-800 whitespace-pre-line">{{ $complaint->description }}</p></section>
        @if($complaint->response)<section class="card p-5"><h2 class="font-semibold mb-2">Answer</h2><p class="text-sm text-gray-800 whitespace-pre-line">{{ $complaint->response }}</p><p class="text-xs text-gray-600 mt-3">{{ $complaint->resolver?->name }}, {{ $complaint->resolved_at?->format('d M Y') }}</p></section>@endif
    </div>
    <div class="space-y-4">
        <section class="card p-5"><h2 class="font-semibold mb-3">Time</h2><ul class="space-y-2">
            <li class="soft-row"><span>Time allowed</span><b>{{ Complaint::timeInWords($complaint->category) }}</b></li>
            <li class="soft-row"><span>Answer by</span><b class="{{ $complaint->isLate() ? 'text-red-700' : '' }}">{{ $complaint->answerBy()->format('d M, H:i') }}</b></li>
            @if($complaint->amount)<li class="soft-row"><span>Money</span><b>TZS {{ number_format($complaint->amount) }}</b></li>@endif
            @if($complaint->given_back)<li class="soft-row"><span>Given back</span><b>TZS {{ number_format($complaint->given_back) }}</b></li>@endif</ul>
            @if($complaint->extended_at)<p class="text-sm text-gray-600 mt-3">More time since {{ $complaint->extended_at->format('d M') }}: {{ $complaint->extension_reason }}</p>@endif</section>
        <section class="card p-5"><h2 class="font-semibold mb-3">Looks into it</h2>
            @if($complaint->assignee)<x-person :of="$complaint->assignee" sub="Not part of the matter" />@endif
            @if($complaint->aboutUser)<p class="text-sm text-gray-600 {{ $complaint->assignee ? 'mt-3' : '' }}">It is about {{ $complaint->aboutUser->name }}, who cannot be chosen.</p>@endif
            @if($complaint->isOpen())<form method="POST" action="{{ route('compliance.complaint_assign', $complaint) }}" class="space-y-3 mt-3">@csrf<x-form.select name="assigned_to" aria-label="Who looks into it" required><option value="">Choose a person</option>@foreach($staff as $one)<option value="{{ $one->id }}" @selected($complaint->assigned_to === $one->id)>{{ $one->name }}</option>@endforeach</x-form.select><button type="submit" class="kade-btn kade-btn-outline w-full justify-center">Give it to them</button></form>@endif</section>
        @if(! $insurer)<section class="card p-5"><h2 class="font-semibold mb-3">Bank of Tanzania</h2>
            @if($complaint->bankWaits())<p class="text-sm mb-3 {{ $complaint->answerBankBy()->lt(today()) ? 'text-red-700 font-medium' : 'text-gray-700' }}">The Bank asked on {{ $complaint->bank_asked_on->format('d M Y') }}. Answer by {{ $complaint->answerBankBy()->format('d M Y') }}.</p>
            @elseif($complaint->bank_answered_on)<p class="text-sm text-gray-700 mb-3">The Bank asked on {{ $complaint->bank_asked_on->format('d M Y') }} and was answered on {{ $complaint->bank_answered_on->format('d M Y') }}.</p>@else<p class="text-sm text-gray-600 mb-3">Only when the Bank writes to you about it.</p>@endif
            <div class="grid gap-2"><button type="button" class="kade-btn kade-btn-outline justify-center" onclick="openModal('bank')">{{ $complaint->bankWaits() ? 'We answered the Bank' : 'The Bank asked us' }}</button>
            @if($complaint->bank_asked_on)<a href="{{ route('compliance.complaint_form', $complaint) }}" class="kade-btn kade-btn-outline justify-center" data-look="page" data-look-url="{{ route('compliance.complaint_form', $complaint) }}" data-look-name="Form 1, {{ $complaint->number }}"><i class="ph ph-file-pdf"></i> Form 1</a>@endif</div></section>@endif
    </div>
</div>
@if($complaint->isOpen())
<x-modal id="answer" icon="ph-chat-text" title="Answer" :subtitle="$complaint->complainant_name"><form method="POST" action="{{ route('compliance.complaint_resolve', $complaint) }}" class="space-y-4">@csrf
    <x-field label="What was found and decided" name="response" hint="It is printed in the letter to them, so write it in their language" required :error="$errors->first('response')"><x-form.textarea id="response" name="response" rows="5" maxlength="5000" required>{{ old('response') }}</x-form.textarea></x-field>
    <div class="grid sm:grid-cols-2 gap-4"><x-field label="How it ended" name="outcome" required><x-form.select id="outcome" name="outcome" required>@foreach(array_keys(Complaint::OUTCOMES) as $one)<option @selected(old('outcome') === $one)>{{ $one }}</option>@endforeach</x-form.select></x-field><x-field label="Money given back (TZS)" name="given_back" hint="The payment itself is made in its own place"><x-form.input type="number" step="any" min="0" id="given_back" name="given_back" value="{{ old('given_back') }}" /></x-field></div>
    @include('insurer._buttons', ['modal' => 'answer', 'label' => 'Save the answer'])</form></x-modal>
<x-modal id="moreTime" icon="ph-clock-clockwise" title="More time" subtitle="Once, and at most half the time again"><form method="POST" action="{{ route('compliance.complaint_extend', $complaint) }}" class="space-y-4">@csrf
    <p class="text-sm">The new time is <strong>{{ $complaint->limit(true)->format('d M Y, H:i') }}</strong>.</p><x-field label="Why" name="extension_reason" hint="It is sent to them in a message, so write it in Kiswahili" required><x-form.textarea id="extension_reason" name="extension_reason" rows="3" maxlength="300" required>{{ old('extension_reason') }}</x-form.textarea></x-field>
    @include('insurer._buttons', ['modal' => 'moreTime', 'label' => 'Take more time'])</form></x-modal>
@if($errors->has('response'))<script>document.addEventListener('DOMContentLoaded', () => openModal('answer'));</script>@endif
@endif
@if(! $insurer)<x-modal id="bank" icon="ph-bank" :title="$complaint->bankWaits() ? 'We answered the Bank' : 'The Bank asked us'"><form method="POST" action="{{ route('compliance.complaint_bank', $complaint) }}" class="space-y-4">@csrf<input type="hidden" name="what" value="{{ $complaint->bankWaits() ? 'answered' : 'asked' }}">
    <x-field :label="$complaint->bankWaits() ? 'Day the answer went' : 'Day the letter came'" name="day" :hint="$complaint->bankWaits() ? null : 'The answer is due 10 days after it'" required><x-form.input type="date" id="day" name="day" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}" required /></x-field>@include('insurer._buttons', ['modal' => 'bank', 'label' => 'Save'])</form></x-modal>@endif
@endsection
