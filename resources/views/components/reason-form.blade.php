@props(['id', 'title', 'subtitle' => 'A correcting journal is posted with today\'s date', 'label' => 'Reverse'])
{{-- Takes something back and asks why. Opened with askReason(id, url, name). --}}
<x-modal :id="$id" icon="ph-arrow-counter-clockwise" :title="$title" :subtitle="$subtitle">
    <form method="POST" action="" class="space-y-4">
        @csrf
        <p class="text-sm font-medium" data-name></p>
        <x-field label="Reason" name="reason" required><x-form.textarea :id="$id.'Reason'" name="reason" rows="2" maxlength="255" required></x-form.textarea></x-field>
        <div class="flex justify-end gap-3"><button type="button" class="kade-btn kade-btn-outline" onclick="closeModal('{{ $id }}')">Cancel</button><button type="submit" class="kade-btn kade-btn-danger">{{ $label }}</button></div>
    </form>
</x-modal>
@once
@push('scripts')
<script>
    function askReason(id, url, name) {
        const form = document.querySelector('#' + id + ' form');
        form.action = url;
        form.querySelector('[data-name]').textContent = name;
        openModal(id);
    }
</script>
@endpush
@endonce
