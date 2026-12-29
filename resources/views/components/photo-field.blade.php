@props(['name', 'label' => 'Photo', 'url' => null, 'shape' => 'round', 'hint' => 'JPG or PNG. A clear face, looking ahead.'])
{{-- Choose a picture, or take one with the camera of this device (resources/js/photo.js). `url` may be an Alpine expression through x-bind:data-url. --}}
<div {{ $attributes->class('photo-field') }} x-data="photoField" data-url="{{ $url }}">
    <div class="photo-face"><template x-if="shown"><img :src="shown" alt=""></template><i class="ph ph-user" x-show="! shown"></i></div>
    <div class="min-w-0"><p class="form-label !mb-0">{{ $label }}</p><p class="form-help !mt-0">{{ $hint }}</p>
        <div class="flex flex-wrap gap-2 mt-2"><label class="kade-btn kade-btn-outline kade-btn-sm cursor-pointer"><i class="ph ph-image"></i> Choose a picture<input type="file" class="sr-only" name="{{ $name }}" accept="image/jpeg,image/png,image/webp" x-ref="file" @change="chosen()"></label>
            <button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="hasCamera" @click="start()"><i class="ph ph-camera"></i> Take a picture</button><button type="button" class="kade-btn kade-btn-outline kade-btn-sm" x-show="preview" x-cloak @click="drop()">Leave it out</button></div>
        @error($name)<p class="form-error">{{ $message }}</p>@enderror</div>
    <template x-teleport="body"><div class="photo-camera" x-show="open" x-cloak role="dialog" aria-label="Take a picture" @keydown.escape.window="stop()"><div><video x-ref="video" autoplay playsinline muted></video><div class="flex justify-center gap-3 p-4"><button type="button" class="kade-btn kade-btn-outline" @click="stop()">Cancel</button><button type="button" class="kade-btn kade-btn-primary" @click="take()"><i class="ph ph-camera"></i> Take it</button></div></div></div></template>
</div>
