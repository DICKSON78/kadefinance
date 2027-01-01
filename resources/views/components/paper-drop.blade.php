@props(['name' => 'files[]', 'label' => 'Files', 'required' => false, 'multiple' => true, 'bind' => null, 'office' => false])
@php $most = \App\Models\Document::maxKilobytes($office); $kinds = $office ? \App\Models\Document::OFFICE_FILES : \App\Models\Document::FILES; @endphp
{{-- Several papers at once: chosen, dropped, or photographed with a phone. Large photos are made smaller before they are sent. --}}
<div {{ $attributes }} x-data="paperDrop" data-most="{{ $most }}">
    <div class="paper-drop" :class="over && 'is-over'" @dragover="over = true" @dragleave="over = false" @drop="over = false">
        <i class="ph ph-cloud-arrow-up" x-show="! busy"></i><span class="wheel" style="--wheel:2.25rem" aria-hidden="true" x-show="busy" x-cloak></span>
        <span class="text-sm text-gray-700 text-left"><strong class="block">{{ $label }}</strong><span class="text-xs text-gray-600" x-text="busy ? 'Getting ready…' : 'Choose or drop them here. {{ $office ? 'Photo, PDF, Word or Excel' : 'Photo, PDF or Word' }}, at most {{ round($most / 1024, 1) }} MB each'"></span></span>
        <input type="file" @if($bind) :name="{{ $bind }}" @else name="{{ $name }}" @endif {{ $multiple ? 'multiple' : '' }} accept=".{{ str_replace(',', ',.', $kinds) }}" x-ref="file" @change="chosen()" aria-label="{{ $label }}" {{ $required ? 'required' : '' }}>
    </div>
    <ul class="mt-2 space-y-2" x-show="files.length" x-cloak>
        <template x-for="(one, index) in files" :key="one.url"><li class="flex items-center gap-3 text-sm min-w-0">
            <button type="button" class="paper-thumb !w-11 !h-11" @click="open(one)" :aria-label="'Look at ' + one.name"><template x-if="one.isPicture"><img :src="one.url" alt=""></template><i class="ph ph-file-pdf" x-show="! one.isPicture"></i></button>
            <span class="flex-1 min-w-0 truncate" x-text="one.name"></span><span class="badge badge-red" x-show="one.big">Too large</span>
            <button type="button" class="kade-icon-btn kade-icon-btn-red" @click="remove(index)" aria-label="Leave it out"><i class="ph ph-x"></i></button></li></template>
    </ul>
</div>
