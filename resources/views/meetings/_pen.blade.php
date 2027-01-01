{{-- The box in which minutes are written outside of the room: $words, $rows. --}}
<div class="meet-write">@include('meetings._marks')
    <textarea class="meet-notes" name="minutes" rows="{{ $rows ?? 12 }}" maxlength="50000" aria-label="Minutes" placeholder="What was said and decided" x-ref="notes" x-model="words" @keydown.enter="goOn($event)"></textarea></div>
<p class="text-xs text-gray-600 mt-1.5" x-show="words.trim()" x-text="words.trim().split(/\s+/).length + ' words'"></p>
