@props([
    'save' => 'Save',
    'saveIcon' => 'ph-floppy-disk',
    'drafts' => false,      // a new record: what is written can be kept before the form is complete
    'top' => false,         // the steps in a row above, for pages with a column beside the form
    'stay' => false,        // the server comes back to this page, so the same step opens again
    'changedOnly' => false, // send only the steps that were changed, and the one that is open
    'filled' => false,      // an existing record: every step was filled before
])
{{-- Goes inside a form. Every x-section in it, and everything with data-step, becomes one step (see resources/js/steps.js). --}}
@php
    $waiting = $drafts ? \App\Models\FormDraft::forPage(request()->path())->where('id', '!=', (int) old('_draft')) : collect();
@endphp
<div {{ $attributes->class(['steps', 'steps-top' => $top]) }} data-steps
    data-errors="{{ json_encode($errors->keys()) }}" data-sent="{{ json_encode($errors->any() ? array_keys(old() ?? []) : []) }}"
    @if($stay) data-stay @endif @if($changedOnly) data-changed-only @endif @if($filled) data-filled @endif>
    @if($drafts)
        <input type="hidden" name="_draft" value="{{ old('_draft') }}">
        @foreach($waiting as $draft)
            <div class="steps-draft" data-draft>
                <i class="ph ph-note-pencil"></i>
                <p><b>{{ $draft->label() }}</b> <span>Draft of {{ $draft->updated_at->format('d M, H:i') }}</span></p>
                <a href="{{ route('drafts.show', $draft->id) }}" class="kade-btn kade-btn-outline kade-btn-sm">Continue</a>
                <button type="button" class="kade-icon-btn kade-icon-btn-red" aria-label="Delete this draft" title="Delete this draft" data-draft-delete="{{ route('drafts.destroy', $draft->id) }}"><i class="ph ph-trash"></i></button>
            </div>
        @endforeach
    @endif
    <div class="steps-side">
    <nav class="steps-rail" aria-label="Steps of this form">
        @unless($filled)<div class="steps-progress"><p><b>0%</b> <span></span></p><div role="progressbar" aria-label="How much of the form is filled in" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><i></i></div></div>@endunless
        <ol></ol></nav>
    {{ $under ?? '' }}
    </div>
    <div class="steps-main">
        <div class="steps-body">{{ $slot }}</div>
        <div class="steps-bar">
            <button type="button" class="kade-btn kade-btn-outline" title="Step before" aria-label="Step before" data-steps-back><i class="ph ph-arrow-left"></i> Back</button>
            <span class="steps-count" aria-live="polite"></span>
            @if($drafts)<button type="button" class="kade-btn kade-btn-outline" title="Save draft" aria-label="Save draft" data-steps-draft="{{ route('drafts.store') }}" data-page="{{ request()->path() }}" data-query="{{ request()->getQueryString() }}"><i class="ph ph-note-pencil"></i> Save draft</button>@endif
            <button type="submit" class="kade-btn kade-btn-primary"><i class="ph {{ $saveIcon }}"></i> {{ $save }}</button>
            <button type="button" class="kade-btn steps-next" title="Next step" aria-label="Next step" data-steps-next>Next <i class="ph ph-arrow-right"></i></button>
        </div>
    </div>
</div>
