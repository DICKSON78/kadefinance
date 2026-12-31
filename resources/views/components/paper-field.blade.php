@props(['name', 'label', 'hint' => 'Photo or PDF', 'document' => null])
{{-- One paper: chosen, dropped on the box or photographed. $document is the one already on file. --}}
@php $key = preg_replace('/\[([^\]]+)\]/', '.$1', $name); @endphp
<div {{ $attributes->class('paper-field') }} x-data="photoField" data-paper data-url="{{ $document?->look() === 'image' ? route('documents.thumb', $document) : '' }}">
    <p class="form-label !mb-0">{{ $label }}</p>
    <div class="paper-face" :class="(shown || file) && 'is-filled'">
        <template x-if="shown"><img :src="shown" alt=""></template>
        <span x-show="! shown" class="text-center px-3 min-w-0"><i class="ph" :class="file || {{ $document && $document->look() !== 'image' ? 'true' : 'false' }} ? 'ph-file-pdf' : 'ph-identification-card'"></i><small class="block text-xs text-gray-600 truncate max-w-[11rem]" x-text="file?.name ?? @js($document?->look() !== 'image' ? $document?->name ?? $hint : $hint)"></small></span>
        <input type="file" name="{{ $name }}" accept="image/jpeg,image/png,image/webp,application/pdf" x-ref="file" @change="chosen()" aria-label="{{ $label }}">
    </div>
    <div class="flex flex-wrap gap-2">
        <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" @click="$refs.file.click()"><i class="ph ph-upload-simple"></i> {{ $document ? 'Add a new one' : 'Choose' }}</button>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" x-show="hasCamera" @click="start()"><i class="ph ph-camera"></i> Camera</button>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" x-show="file && file.look !== 'file'" x-cloak @click="lookAt(file.look, file.url, file.name)"><i class="ph ph-eye"></i> Look</button>
        <button type="button" class="kade-btn kade-btn-outline kade-btn-xs" x-show="file" x-cloak @click="drop()">Leave it out</button>
        @if($document)<button type="button" class="kade-btn kade-btn-outline kade-btn-xs" x-show="! file" data-look="{{ $document->look() }}" data-look-url="{{ route('documents.show', $document) }}" data-look-name="{{ $document->type }}"><i class="ph ph-eye"></i> Look</button>@endif
    </div>
    @error($key)<p class="form-error">{{ $message }}</p>@enderror
    <template x-teleport="body"><div class="photo-camera" x-show="open" x-cloak role="dialog" aria-label="Take a picture" @keydown.escape.window="stop()"><div><video x-ref="video" autoplay playsinline muted></video><div class="flex justify-center gap-3 p-4"><button type="button" class="kade-btn kade-btn-outline" @click="stop()">Cancel</button><button type="button" class="kade-btn kade-btn-primary" @click="take()"><i class="ph ph-camera"></i> Take it</button></div></div></div></template>
</div>
