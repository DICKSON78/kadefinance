{{-- Draw or upload one's own signature. Opened with openModal('mySignature'). --}}
@php $user = auth()->user(); $ink = \App\Support\Pictures::data($user->signature_path); @endphp
<x-modal id="mySignature" icon="ph-signature" title="My signature" subtitle="It goes on a paper only when you sign it yourself"><form method="POST" action="{{ route('approvals.signature') }}" enctype="multipart/form-data" class="space-y-4" x-data="signaturePad()" @submit="take()">@csrf
    @if($ink)<div><p class="form-label">Now</p><div class="ltr-ink"><img src="{{ $ink }}" alt="Your signature"></div></div>@endif
    <div><div class="flex items-center justify-between"><p class="form-label">{{ $ink ? 'Draw a new one' : 'Draw it here' }}</p><button type="button" class="text-sm underline" x-show="drawn" @click="clear()">Clear</button></div>
        <canvas x-ref="pad" width="900" height="300" class="ltr-pad" aria-label="Draw your signature" @pointerdown="start($event)" @pointermove="move($event)" @pointerup="drawing = false" @pointercancel="drawing = false"></canvas><input type="hidden" name="drawn" x-ref="drawn" disabled></div>
    <x-field label="Or a photo of it, in dark ink on white paper" name="signature_file"><input id="signature_file" type="file" name="signature" accept="image/png,image/jpeg,image/webp" class="kade-input"></x-field>
    <x-field label="Your title under it" name="signature_title"><x-form.input id="signature_title" name="title" maxlength="120" :value="$user->signature_title" placeholder="Managing Director" /></x-field>
    @include('insurer._buttons', ['modal' => 'mySignature', 'label' => 'Keep it'])</form></x-modal>
