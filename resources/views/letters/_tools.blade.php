<div class="ltr-tools" role="toolbar" aria-label="Style of the words">
    <select aria-label="Kind of line" @change="dress('formatBlock', $el.value); $el.value = 'p'"><option value="p">Text</option><option value="h2">Heading</option><option value="h3">Small heading</option></select>
    @foreach([['bold', 'ph-text-b', 'Bold'], ['italic', 'ph-text-italic', 'Italic'], ['underline', 'ph-text-underline', 'Underline'], null, ['insertUnorderedList', 'ph-list-bullets', 'List'], ['insertOrderedList', 'ph-list-numbers', 'Numbered list'], null, ['justifyLeft', 'ph-text-align-left', 'Left'], ['justifyCenter', 'ph-text-align-center', 'Middle'], ['justifyRight', 'ph-text-align-right', 'Right'], ['justifyFull', 'ph-text-align-justify', 'Both sides'], null, ['undo', 'ph-arrow-counter-clockwise', 'Undo'], ['redo', 'ph-arrow-clockwise', 'Redo']] as $tool)
        @if($tool)<button type="button" title="{{ $tool[2] }}" aria-label="{{ $tool[2] }}" :class="marks.{{ $tool[0] }} && 'is-on'" @mousedown.prevent @click="dress('{{ $tool[0] }}')"><i class="ph {{ $tool[1] }}"></i></button>@else<span></span>@endif
    @endforeach
    <button type="button" title="Table" aria-label="Table" @mousedown.prevent @click="table()"><i class="ph ph-table"></i></button>
</div>
