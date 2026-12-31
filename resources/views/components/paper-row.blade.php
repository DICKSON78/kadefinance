@props(['document', 'canCheck' => false, 'canDelete' => false, 'label' => null])
{{-- One paper on file: a small picture, what became of it, and what can be done with it. --}}
@php
    [$tone, $said] = match (true) {
        $document->verdict === 'Refused' => ['red', 'Refused'],
        $document->isExpired() => ['red', 'Expired'],
        $document->verdict === 'Accepted' => ['green', 'Checked'],
        default => ['amber', 'To be checked'],
    };
@endphp
<div class="flex flex-wrap sm:flex-nowrap items-center gap-3 py-3">
    <button type="button" class="paper-thumb" data-look="{{ $document->look() }}" data-look-url="{{ route('documents.show', $document) }}" data-look-name="{{ $document->type }}, {{ $document->name }}" aria-label="Look at {{ $document->type }}">
        @if($document->look() === 'image')<img src="{{ route('documents.thumb', $document) }}" alt="" loading="lazy">@else<i class="ph {{ $document->look() === 'pdf' ? 'ph-file-pdf' : 'ph-file-doc' }}"></i>@endif
    </button>
    <div class="min-w-0 flex-1">
        <p class="font-semibold text-sm">{{ $label ?? $document->type }} <span class="badge badge-{{ $tone }} ml-1">{{ $said }}</span></p>
        <p class="text-xs text-gray-600 truncate">{{ $document->name }}, {{ number_format(max(1, $document->size / 1024)) }} KB, {{ $document->created_at->format('d M Y') }}</p>
        @if($document->verdict === 'Refused')<p class="text-xs text-red-700">{{ $document->refusal_reason }}</p>
        @elseif($document->checker || $document->expires_on)<p class="text-xs text-gray-600">{{ implode('. ', array_filter([$document->checker ? 'Checked by '.$document->checker->name.' on '.$document->checked_at?->format('d M Y') : null, $document->expires_on ? 'Valid until '.$document->expires_on->format('d M Y') : null])) }}</p>@endif
    </div>
    <div class="flex items-center gap-1.5 shrink-0 ml-auto no-print">
        @if($canCheck && $document->verdict !== 'Accepted')<form method="POST" action="{{ route('documents.check', $document) }}">@csrf<input type="hidden" name="verdict" value="Accepted"><button type="submit" class="kade-icon-btn kade-icon-btn-green" title="It is good" aria-label="Accept {{ $document->type }}"><i class="ph ph-check"></i></button></form>@endif
        @if($canCheck)<button type="button" class="kade-icon-btn kade-icon-btn-blue" title="Refuse it, or write when it expires" aria-label="Check {{ $document->type }}" onclick="checkPaper(@js(route('documents.check', $document)), @js($document->type), @js($document->verdict), @js($document->expires_on?->toDateString()), @js($document->refusal_reason))"><i class="ph ph-clipboard-text"></i></button>@endif
        <a href="{{ route('documents.show', [$document, 'download' => 1]) }}" class="kade-icon-btn" title="Download" aria-label="Download {{ $document->type }}"><i class="ph ph-download-simple"></i></a>
        @if($canDelete)<form method="POST" action="{{ route('documents.destroy', $document) }}" data-confirm="Delete {{ $document->type }}? The file cannot be brought back.">@csrf @method('DELETE')<button type="submit" class="kade-icon-btn kade-icon-btn-red" aria-label="Delete {{ $document->type }}"><i class="ph ph-trash"></i></button></form>@endif
    </div>
</div>
@if($canCheck)@once
@push('scripts')
<x-modal id="paperCheck" icon="ph-clipboard-text" title="Check this paper" subtitle="Look at the paper itself first">
    <form method="POST" action="" class="space-y-4" x-data="{ verdict: 'Accepted' }" @paper-check.window="verdict = $event.detail">
        @csrf
        <p class="font-semibold" id="paperCheckName"></p>
        <x-field label="Result" name="verdict" required><x-form.select id="paperVerdict" name="verdict" x-model="verdict"><option value="Accepted">It is good</option><option value="Refused">Refused</option></x-form.select></x-field>
        <div x-show="verdict === 'Refused'"><x-field label="Why it is refused" name="refusal_reason"><x-form.input id="paperReason" name="refusal_reason" maxlength="255" placeholder="It cannot be read, or it belongs to somebody else" ::required="verdict === 'Refused'" /></x-field></div>
        <div x-show="verdict === 'Accepted'"><x-field label="Valid until" name="expires_on" hint="Leave empty when it has no last day"><x-form.input type="date" id="paperExpires" name="expires_on" /></x-field></div>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('paperCheck')">Cancel</button><button type="submit" class="kade-btn kade-btn-primary">Save</button></div>
    </form>
</x-modal>
<script>
    function checkPaper(url, name, verdict, expires, reason) {
        const form = document.querySelector('#paperCheck form');
        form.action = url;
        document.getElementById('paperCheckName').textContent = name;
        document.getElementById('paperExpires').value = expires ?? '';
        document.getElementById('paperReason').value = reason ?? '';
        window.dispatchEvent(new CustomEvent('paper-check', { detail: verdict === 'Refused' ? 'Refused' : 'Accepted' }));
        openModal('paperCheck');
    }
</script>
@endpush
@endonce @endif
