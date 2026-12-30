@php
    use App\Http\Controllers\LetterController;
    $user = auth()->user(); $ink = $user->can('letters.sign') ? \App\Support\Pictures::data($user->signature_path) : null;
@endphp
<nav class="mail-folders ltr-side" aria-label="Letters">
    @can('letters.write')<button type="button" class="mail-compose-btn" onclick="openModal('newLetter')"><i class="ph ph-plus"></i> New letter</button>@endcan
    <div class="mail-folder-list">
        @can('letters.write')@foreach(LetterController::FOLDERS as $key => [$name, $icon])<a href="{{ route('letters.index', $key === 'all' ? [] : ['folder' => $key]) }}" class="mail-folder {{ $folder === $key ? 'is-on' : '' }}" @if($folder === $key) aria-current="page" @endif><i class="{{ $folder === $key ? 'ph-fill' : 'ph' }} {{ $icon }}"></i><span>{{ $name }}</span>@if($counts[$key] ?? 0)<b>{{ $counts[$key] }}</b>@endif</a>@endforeach @endcan
        <p class="mail-heading">Office</p>
        @can('messages.manage')<a href="{{ route('letters.templates') }}" class="mail-folder {{ $folder === 'templates' ? 'is-on' : '' }}"><i class="ph ph-stack"></i><span>Templates</span></a>@endcan
        @can('settings.manage')<a href="{{ route('letters.letterhead') }}" class="mail-folder {{ $folder === 'letterhead' ? 'is-on' : '' }}"><i class="ph ph-stamp"></i><span>Letterhead and stamp</span></a>@endcan
        @can('letters.sign')<button type="button" class="mail-folder w-full text-left" onclick="openModal('mySignature')"><i class="ph ph-signature"></i><span>My signature</span>@unless($ink)<i class="ph-fill ph-warning-circle !text-amber-700" title="Not put in yet"></i>@endunless</button>@endcan
    </div>
</nav>
@can('letters.write')
<x-modal id="newLetter" icon="ph-envelope-open" title="New letter" subtitle="Choose who gets it and what it starts from"><form data-manual method="GET" action="{{ route('letters.create') }}" class="space-y-4" x-data="letterStart(@js(route('letters.people')), @js($templates->map->only(['id', 'name', 'about'])->values()))">
    <div class="ltr-choice" role="radiogroup" aria-label="Who gets it"><button type="button" role="radio" :aria-checked="! other" @click="other = false; template = ''"><i class="ph ph-user"></i> A client</button><button type="button" role="radio" :aria-checked="other" @click="other = true; client = null; loan = ''; template = ''"><i class="ph ph-buildings"></i> Somebody else</button></div>
    <div x-show="! other"><label for="letter_who" class="form-label">Client</label>
        <template x-if="! client"><div class="relative"><input id="letter_who" type="search" class="kade-input" placeholder="Name, number, phone or loan" autocomplete="off" x-model="text" @input.debounce.250ms="look()"><ul class="ltr-found" x-show="text.length > 1"><template x-for="one in found" :key="one.id"><li><button type="button" @click="client = one; text = ''; loan = one.loans[0]?.id ?? ''"><b x-text="one.name"></b> <span x-text="one.no"></span></button></li></template><li x-show="! found.length" class="px-3 py-2 text-gray-600" x-text="looking ? 'Looking…' : 'Nobody found.'"></li></ul></div></template>
        <template x-if="client"><div class="soft-row flex items-center justify-between gap-3"><span><b x-text="client.name"></b> <span class="text-gray-600" x-text="client.no"></span></span><input type="hidden" name="client" :value="client.id"><button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="client = null; loan = ''">Change</button></div></template></div>
    <div x-show="client && client.loans.length"><label for="letter_loan" class="form-label">About the loan</label><select id="letter_loan" class="kade-input" x-model="loan" :name="loan ? 'loan' : null"><option value="">No loan</option><template x-for="one in client?.loans ?? []" :key="one.id"><option :value="one.id" x-text="`${one.no}, ${one.status}`" :selected="one.id == loan"></option></template></select></div>
    <div><label for="letter_template" class="form-label">Start from</label><select id="letter_template" class="kade-input" x-model="template" :name="template ? 'template' : null"><option value="">An empty letter</option><template x-for="one in fitting" :key="one.id"><option :value="one.id" x-text="one.name"></option></template></select></div>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('newLetter')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary" :disabled="! other && ! client">Write</button></div></form></x-modal>
@endcan
@can('letters.sign')
<x-modal id="mySignature" icon="ph-signature" title="My signature" subtitle="It goes on a letter only when you sign it"><form method="POST" action="{{ route('letters.signature') }}" enctype="multipart/form-data" class="space-y-4" x-data="signaturePad()" @submit="take()">@csrf
    @if($ink)<div><p class="form-label">Now</p><div class="ltr-ink"><img src="{{ $ink }}" alt="Your signature"></div></div>@endif
    <div><div class="flex items-center justify-between"><p class="form-label">{{ $ink ? 'Draw a new one' : 'Draw it here' }}</p><button type="button" class="text-sm underline" x-show="drawn" @click="clear()">Clear</button></div>
        <canvas x-ref="pad" width="900" height="300" class="ltr-pad" aria-label="Draw your signature" @pointerdown="start($event)" @pointermove="move($event)" @pointerup="drawing = false" @pointercancel="drawing = false"></canvas><input type="hidden" name="drawn" x-ref="drawn" disabled></div>
    <x-field label="Or a photo of it, in dark ink on white paper" name="signature_file"><input id="signature_file" type="file" name="signature" accept="image/png,image/jpeg,image/webp" class="kade-input"></x-field>
    <x-field label="Your title on letters" name="signature_title"><x-form.input id="signature_title" name="title" maxlength="120" :value="$user->signature_title" placeholder="Managing Director" /></x-field>
    @include('insurer._buttons', ['modal' => 'mySignature', 'label' => 'Keep it'])</form></x-modal>
@endcan
