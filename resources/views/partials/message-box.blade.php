{{-- A message with places to fill in. Clicking a place writes it where the cursor is. --}}
<div x-data="{ put(place) { const box = this.$refs.box; box.setRangeText('{' + place + '}', box.selectionStart, box.selectionEnd, 'end'); box.focus(); box.dispatchEvent(new Event('input')) }, size: 0 }" x-init="size = $refs.box.value.length">
    <label class="form-label" for="{{ $id }}">Message <span class="req">*</span></label>
    <textarea id="{{ $id }}" name="message" rows="4" maxlength="{{ $max }}" class="kade-input" x-ref="box" @input="size = $refs.box.value.length" required>{{ old('message', $value ?? '') }}</textarea>
    <p class="form-help"><span x-text="size"></span> letters. An SMS holds about 160.</p>
    <div class="flex flex-wrap gap-1.5 mt-2">@foreach(\App\Support\MessageText::PLACES as $place => $label)<button type="button" class="kade-chip !px-2 !py-1 !text-xs" @click="put('{{ $place }}')">{{ $label }}</button>@endforeach</div>
    @error('message')<p class="form-error">{{ $message }}</p>@enderror
</div>
