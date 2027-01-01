{{-- Where the signatures of a paper stand: $state from Signings::state(), $what it is, $askNote when the last one may have to give a reason. --}}
@php
    $me = auth()->user(); $ink = \App\Support\Pictures::data($me->signature_path);
    $key = $state['kind'].$state['id'].preg_replace('/\W/', '', $state['ref']); $signing = $state['signing'];
@endphp
<section class="card mb-4 no-print" aria-label="Signatures">
    <div class="card-header"><div><h2 class="font-semibold">Signatures</h2><p class="text-sm text-gray-600">
        @if($state['isDone'] && ! $state['isUntouched']) What was signed was changed outside the system. Do not trust it.
        @elseif($state['isDone'] && $state['isStale']) Signed by all on {{ $signing->completed_at->format('d M Y') }}. The terms were changed since then, so new papers do not carry the signatures.
        @elseif($state['isDone']) Signed by all on {{ $signing->completed_at->format('d M Y') }}. Code {{ $signing->code() }}
        @elseif($state['waitsFor'] === []) Nobody can sign the next step. Add a user with that role.
        @else Waits for {{ implode(' or ', array_slice($state['waitsFor'], 0, 3)) }}{{ count($state['waitsFor']) > 3 ? ' and others' : '' }}@endif</p></div>
        <div class="flex flex-wrap gap-2">
            @if($state['mayReturn'])<button type="button" class="kade-btn kade-btn-outline" onclick="openModal('back{{ $key }}')"><i class="ph ph-arrow-u-up-left"></i> Send back</button>@endif
            @if($state['mine'])<button type="button" class="kade-btn kade-btn-primary" onclick="{{ ($stopped ?? null) ? "document.dispatchEvent(new Event('".$stopped."'))" : "openModal('".($ink ? 'sign'.$key : 'mySignature')."')" }}"><i class="ph ph-signature"></i> {{ $ink ? 'Sign' : 'Put in my signature' }}</button>@endif
        </div></div>
    <ol class="sign-steps" style="--steps:{{ count($state['steps']) }}">
        @foreach($state['steps'] as $at => $step)
            <li class="{{ $step['signature'] ? 'is-done' : ($at === $state['next'] ? 'is-now' : '') }}" @if($at === $state['next']) aria-current="step" @endif>
                <span class="sign-dot">@if($step['signature'])<i class="ph ph-check"></i>@else{{ $at + 1 }}@endif</span>
                <div class="min-w-0"><b>{{ $step['title'] }}</b>
                @if($one = $step['signature'])<p>{{ $one->name }}{{ $one->title ? ', '.$one->title : '' }}</p><p class="text-gray-600">{{ $one->signed_at->format('d M Y, H:i') }}</p>@if($one->note)<p class="text-gray-600">{{ $one->note }}</p>@endif
                @else<p class="text-gray-600">{{ $step['role'] }}</p>@endif</div>
            </li>
        @endforeach
    </ol>
    @if($state['before']->isNotEmpty())<details class="px-5 pb-4 text-sm"><summary class="cursor-pointer text-gray-600">Earlier signatures that no longer count ({{ $state['before']->count() }})</summary>
        <ul class="mt-2 space-y-1">@foreach($state['before'] as $old)<li>{{ $old->signatures->pluck('name')->implode(', ') }}. {{ $old->voided_at?->format('d M Y, H:i') }}: {{ rtrim((string) $old->void_reason, '.') }}{{ $old->voider ? ', '.$old->voider->name : '' }}.</li>@endforeach</ul></details>@endif
</section>
@if($state['mine'] && ! $ink)<x-signature-modal />@endif
@if($state['mine'] && $ink)
<x-modal id="sign{{ $key }}" icon="ph-signature" :title="'Sign: '.$state['steps'][$state['next']]['title']" :subtitle="$what"><form method="POST" action="{{ route('approvals.sign', [$state['kind'], $state['id']]) }}" class="space-y-4">@csrf
    <input type="hidden" name="seen" value="{{ $state['seen'] }}"><input type="hidden" name="ref" value="{{ $state['ref'] }}">
    <div class="ltr-ink"><img src="{{ $ink }}" alt="Your signature"></div>
    <p class="text-sm text-gray-600">You sign what this page shows now. If it changes later, your signature no longer counts.@if($state['isLast']) Yours is the last signature: it takes effect at once.@endif</p>
    <x-field :label="($askNote ?? false) && $state['isLast'] ? 'Reason for approving above the limit' : 'Note'" name="note" :required="($askNote ?? false) && $state['isLast']"><x-form.input id="note{{ $key }}" name="note" maxlength="255" :value="old('note')" :required="($askNote ?? false) && $state['isLast']" /></x-field>
    @include('insurer._buttons', ['modal' => 'sign'.$key, 'label' => 'Sign'])</form></x-modal>
@endif
@if($state['mayReturn'])
<x-modal id="back{{ $key }}" icon="ph-arrow-u-up-left" title="Send back" subtitle="All signatures so far stop counting"><form method="POST" action="{{ route('approvals.send_back', [$state['kind'], $state['id']]) }}" class="space-y-4">@csrf
    <input type="hidden" name="ref" value="{{ $state['ref'] }}">
    <x-field label="What has to be put right" name="reason" required><x-form.input id="reason{{ $key }}" name="reason" maxlength="200" required /></x-field>
    @include('insurer._buttons', ['modal' => 'back'.$key, 'label' => 'Send back'])</form></x-modal>
@endif
