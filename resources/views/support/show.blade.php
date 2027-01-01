@extends('layouts.app')
@section('title', $request->number.' - FedhaDesk')
@section('content')
@php
    [$icon, $about] = \App\Models\SupportRequest::KINDS[$request->kind];
    $to = fn (string $what): string => route(($isPlatform ? 'saas.support.' : 'support.').$what, $request);
    $asksBranches = $request->kind === 'branches';
@endphp
<a href="{{ route($isPlatform ? 'saas.support' : 'support.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-[#4E5186] hover:underline mb-3"><i class="ph ph-arrow-left"></i> Support</a>
<x-hero :title="$request->subject" :icon="$icon" :over="$request->number" :status="$request->status === 'Waiting' && ! $isPlatform ? 'With FedhaDesk' : $request->status" :tone="$request->tone()" :facts="[['ph-bank', $isPlatform ? $request->institution->name : null], ['ph-user', $request->author?->name], ['ph-tag', $about], ['ph-calendar-blank', $request->created_at->format('d M Y H:i')]]">
    @if($isPlatform)
        @if($asksBranches && $request->branches_given === null)<button type="button" class="kade-btn kade-btn-primary" onclick="openModal('giveBranches')"><i class="ph ph-buildings"></i> Give branches</button>@endif
        <form method="POST" action="{{ route('saas.institutions.enter', $request->institution) }}">@csrf<input type="hidden" name="page" value="{{ $request->page }}"><button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-sign-in"></i> Look inside</button></form>
    @endif
    @if($request->isOpen())<form method="POST" action="{{ $to('close') }}">@csrf<button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-check"></i> Close</button></form>@endif
</x-hero>
<div class="grid lg:grid-cols-[minmax(0,1fr)_20rem] gap-4 items-start">
    <section class="card p-5" x-data="supportTalk(@js(['news' => $to('news'), 'send' => $to('answer'), 'after' => (int) $request->messages->max('id'), 'isCorner' => false, 'here' => $isHere, 'idle' => (int) config('session.lifetime')]))">
        <p class="chat-now" :class="here && 'is-here'" x-text="here ? '{{ $isPlatform ? 'They read along now' : 'FedhaDesk is here now' }}' : '{{ $isPlatform ? 'They are not on this talk now' : 'FedhaDesk is away now and answers here' }}'"></p>
        <ul class="talk">@foreach($request->messages as $one)
            <li @class(['is-mine' => $one->from_platform === $isPlatform])><p class="talk-who">{{ $one->from_platform ? 'FedhaDesk' : ($one->user?->name ?? 'Somebody who left') }} <time>{{ $one->created_at->format('d M, H:i') }}</time></p>
                <div>{!! nl2br(e($one->body)) !!}@if($one->file_path)<a href="{{ route('support.file', $one) }}" target="_blank" rel="noopener"><i class="ph ph-paperclip"></i> {{ $one->file_name }}</a>@endif</div></li>
        @endforeach</ul>
        @include('support._said')
        <p class="chat-wrong" x-show="problem" x-text="problem" role="alert" x-cloak></p>
        <form method="POST" action="{{ $to('answer') }}" enctype="multipart/form-data" @submit.prevent.stop="send()" class="space-y-3 border-t border-[#E1E5F0] pt-4 mt-5">@csrf
            <x-field :label="$request->isOpen() ? 'Write' : 'Write, and it opens again'" name="body" required><x-form.textarea id="body" name="body" rows="3" maxlength="4000" x-ref="words" x-model="words" @input="typed = Date.now()" required>{{ old('body') }}</x-form.textarea></x-field>
            <div class="flex flex-wrap items-center justify-between gap-3"><input type="file" name="file" x-ref="file" accept="image/*,application/pdf" aria-label="Picture or PDF" class="kade-input !w-auto max-w-full"><button type="submit" class="kade-btn kade-btn-primary" :disabled="isSending"><i class="ph ph-paper-plane-tilt"></i> Send</button></div>
        </form>
    </section>
    <div class="space-y-4">
        @if($asksBranches)<section class="card p-5"><h2 class="font-semibold mb-3">Branches</h2><ul class="space-y-2">
            <li class="soft-row"><span>Asked</span><b>{{ number_format($request->branches_asked) }}</b></li><li class="soft-row"><span>Given</span><b>{{ $request->branches_given === null ? 'Not yet' : number_format($request->branches_given) }}</b></li>
            @if($request->invoice)<li class="soft-row"><span>{{ $request->invoice->invoice_no }}</span><b>{{ $request->invoice->status }}</b></li>@endif</ul>
            @if($request->invoice && ! $isPlatform && $request->invoice->status !== 'Paid')@can('billing.manage')<a href="{{ route('billing.index') }}" class="kade-btn kade-btn-primary w-full justify-center mt-3">Pay the invoice</a>@endcan @endif</section>@endif
        @if($isPlatform)<section class="card p-5"><h2 class="font-semibold mb-3">Who asks</h2><x-person :of="$request->author" :sub="$request->author?->email" />
            @if($request->author?->phone)<a href="tel:{{ $request->author->phone }}" class="inline-flex items-center gap-1.5 text-sm font-medium text-[#4E5186] mt-2"><i class="ph ph-phone"></i> {{ $request->author->phone }}</a>@endif
            <p class="text-sm text-gray-600 mt-3">{{ $request->institution->name }}@if($request->page), on the page <b class="break-all">{{ $request->page }}</b>@endif</p></section>
        @elseif($request->page)<section class="card p-5"><h2 class="font-semibold mb-1">Page</h2><a href="{{ $request->page }}" class="text-sm text-[#4E5186] hover:underline break-all">{{ $request->page }}</a></section>@endif
        @if(! $isPlatform)<section class="card p-5 flex gap-3 !bg-[#EEF0FA]"><i class="ph-fill ph-info text-xl text-[#5F6299]"></i><p class="text-sm text-gray-700">To find the fault, FedhaDesk Support may open your system and look. It cannot change anything, and each visit is in your audit trail. Never send a password.</p></section>@endif
    </div>
</div>
@if($isPlatform && $asksBranches && $request->branches_given === null)
<x-modal id="giveBranches" icon="ph-buildings" title="Give branches" :subtitle="$request->institution->name">
    <form method="POST" action="{{ $to('give') }}" class="space-y-4">@csrf
        <div class="grid sm:grid-cols-2 gap-4"><x-field label="How many more" name="branches" required><x-form.input type="number" id="branches" name="branches" min="1" max="500" :value="old('branches', $request->branches_asked)" required /></x-field>
            <x-field label="Price (TZS)" name="price" hint="Once. Empty or 0 is free"><x-form.input type="number" id="price" name="price" min="0" step="1" :value="old('price')" /></x-field></div>
        <x-field label="A word to them" name="note"><x-form.textarea id="note" name="note" rows="3" maxlength="1000">{{ old('note') }}</x-form.textarea></x-field>
        <p class="form-help">With a price they get an invoice, and the branches open when it is paid. To charge every month, make them their own plan.</p>
        @include('insurer._buttons', ['modal' => 'giveBranches', 'label' => 'Give'])
    </form>
</x-modal>
@endif
@endsection
