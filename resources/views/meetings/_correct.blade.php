{{-- The modals behind _row_buttons. --}}
<x-modal id="correct" size="lg" icon="ph-pencil-simple" title="Edit the minutes" subtitle="What they said before stays in the audit trail"><form method="POST" action="" class="space-y-4" x-data="minutes()" @minutes-open.window="words = $event.detail">@csrf @method('PUT')
    <p class="text-sm font-medium" data-name></p>
    <div>@include('meetings._pen', ['rows' => 14])</div>
    @include('vicoba._foot', ['id' => 'correct', 'label' => 'Save the minutes'])</form></x-modal>
<x-modal id="remove" icon="ph-trash" title="What should be deleted?" subtitle="Who deleted it, when and why stays in the audit trail"><form method="POST" action="" class="space-y-4">@csrf @method('DELETE')
    <p class="text-sm font-medium" data-name></p>
    <div class="grid gap-3">@foreach(['minutes' => ['ph-eraser', 'Only the minutes', 'The meeting, who came and the follow-ups stay.'], 'record' => ['ph-notebook', 'The whole record', 'The meeting goes with its minutes, people, follow-ups and papers.']] as $key => [$icon, $name, $what])<label class="flex items-start gap-3 rounded-xl border border-gray-200 p-3.5 cursor-pointer has-[:checked]:border-[#E3A493] has-[:checked]:bg-[#FDF4F1] has-[:disabled]:opacity-60 has-[:disabled]:cursor-not-allowed"><input type="radio" name="what" value="{{ $key }}" class="mt-1 accent-[#C8432B]" required><i class="ph {{ $icon }} text-xl text-[#C8432B]"></i><span class="min-w-0"><b class="block text-sm font-semibold">{{ $name }}</b><small class="block text-xs text-gray-600" data-what="{{ $what }}">{{ $what }}</small></span></label>@endforeach</div>
    <x-field label="Why" name="remove_why" required><x-form.textarea id="remove_why" name="reason" rows="2" minlength="3" maxlength="255" placeholder="It was only a test" required></x-form.textarea></x-field>
    <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('remove')">Cancel</button><button type="submit" class="kade-btn kade-btn-danger"><i class="ph ph-trash"></i> Delete</button></div></form></x-modal>
@push('scripts')
<script>
    function correctMinutes(button) {
        const form = document.querySelector('#correct form');
        form.action = button.dataset.url;
        form.querySelector('[data-name]').textContent = button.dataset.name;
        window.dispatchEvent(new CustomEvent('minutes-open', { detail: button.dataset.words }));
        openModal('correct');
    }
    function deleteMeeting(button) {
        const form = document.querySelector('#remove form');
        const may = { minutes: button.dataset.minutes, record: button.dataset.record && ! button.dataset.signed };
        form.reset();
        form.action = button.dataset.url;
        form.querySelector('[data-name]').textContent = button.dataset.name;
        form.querySelectorAll('[name="what"]').forEach(one => {
            const words = one.closest('label').querySelector('[data-what]');
            const isSigned = one.value === 'record' && button.dataset.record && button.dataset.signed;
            one.disabled = ! may[one.value];
            one.closest('label').hidden = ! may[one.value] && ! isSigned;
            words.textContent = isSigned ? 'Signed minutes are kept with it. Its host removes them first.' : words.dataset.what;
        });
        (form.querySelector('[name="what"]:not(:disabled)') ?? {}).checked = true;
        openModal('remove');
    }
</script>
@endpush
