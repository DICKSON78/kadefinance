@extends('layouts.app')

@section('title', 'Constitution and papers - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Constitution and papers" :subtitle="$group?->name"><x-slot:actions>@include('vicoba._picker', ['one' => true])@if($group)<a href="{{ route('vicoba.group.certificate', $group) }}" data-look="pdf" data-look-url="{{ route('vicoba.group.certificate', [$group, 'view' => 'pdf']) }}" data-look-name="Certificate of {{ $group->name }}" class="kade-btn kade-btn-outline"><i class="ph ph-seal-check"></i> Certificate</a><a href="{{ route('vicoba.paper', [$group, 'constitution']) }}" data-look="page" data-look-url="{{ route('vicoba.paper', [$group, 'constitution']) }}" data-look-name="Constitution of {{ $group->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-printer"></i> Print constitution</a>@endif</x-slot:actions></x-page-head>
@if(! $group) @include('vicoba._none') @else
<div class="grid grid-cols-1 lg:grid-cols-[minmax(0,1fr)_24rem] gap-4 items-start">
    <form method="POST" action="{{ route('vicoba.constitution', $group) }}" class="card p-5 space-y-5">@csrf @method('PUT')
        <p class="text-sm text-gray-600">The words are made from the rules of your group, under the thirteen parts the regulations ask for. Change what you want; an emptied part goes back to the ready words.</p>
        @foreach($sections as $key => $part)<div><label class="form-label" for="part-{{ $key }}">{{ $loop->iteration }}. {{ $part['title'] }} <span class="font-normal text-gray-500">({{ $part['law'] }})</span></label>
            <textarea class="kade-input" id="part-{{ $key }}" name="sections[{{ $key }}]" rows="{{ min(12, max(3, substr_count($part['text'], "\n") + (int) ceil(mb_strlen($part['text']) / 110) + 1)) }}" maxlength="10000" data-ready="{{ $part['own'] ? '' : $part['text'] }}">{{ $part['text'] }}</textarea></div>@endforeach
        <div class="flex justify-end"><button type="submit" class="kade-btn kade-btn-primary">Save constitution</button></div>
    </form>
    <section class="card p-5"><h2 class="font-semibold">To be registered</h2><p class="text-sm text-gray-600 mb-3">With the Bank of Tanzania or the council it chose. Microfinance (Community Microfinance Groups) Regulations, GN 678 of 2019.</p>
        <ul class="space-y-3 text-sm">@foreach($checks as $check)<li class="flex gap-3"><i class="ph-fill {{ $check['ok'] === null ? 'ph-circle-dashed text-gray-400' : ($check['ok'] ? 'ph-check-circle text-green-700' : 'ph-warning-circle text-amber-600') }} text-lg"></i><span class="min-w-0"><span class="font-medium">{{ $check['label'] }}</span><span class="block text-gray-600">@if($check['url'])<a href="{{ $check['url'] }}" class="underline underline-offset-2" @if(str_contains($check['url'], '/papers/')) data-look="page" data-look-url="{{ $check['url'] }}" data-look-name="{{ $check['detail'] }}" @endif>{{ $check['detail'] }}</a>@else{{ $check['detail'] }}@endif</span></span></li>@endforeach</ul>
        @if($unsigned->isNotEmpty())<button type="button" class="kade-btn kade-btn-outline kade-btn-sm mt-4" onclick="openModal('consent')"><i class="ph ph-signature"></i> Write who signed the consent</button>@endif</section>
</div>
<x-modal id="consent" icon="ph-signature" title="Who signed the consent" subtitle="Tick only those whose signed paper you hold"><form method="POST" action="{{ route('vicoba.consent', $group) }}" class="space-y-4">@csrf @method('PUT')
    <div class="max-h-72 overflow-y-auto space-y-2 text-sm">@foreach($unsigned as $member)<label class="flex items-center gap-3"><input type="checkbox" name="clients[]" value="{{ $member->client_id }}"> {{ $member->name }} <span class="text-gray-500">{{ $member->member_no }}</span></label>@endforeach</div>
    <x-field label="Signed on" name="day" required><x-form.input type="date" name="day" :value="old('day', today()->toDateString())" max="{{ today()->toDateString() }}" required /></x-field>
    @include('vicoba._foot', ['id' => 'consent', 'label' => 'Save'])</form></x-modal>
@push('scripts')<script>
    // Ready words follow the rules of the group, so they are sent only when somebody changed them.
    document.querySelector('form[action$="/constitution"]')?.addEventListener('submit', event => event.target.querySelectorAll('textarea[data-ready]').forEach(field => { if (field.dataset.ready !== '' && field.value.trim() === field.dataset.ready.trim()) { field.value = ''; } }));
</script>@endpush
@endif
@endsection
