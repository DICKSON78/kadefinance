{{-- The papers of one record and the place to add more. See partials.documents. --}}
@php $canCheck = $canAdd && in_array($kind, ['loan', 'client', 'guarantor', 'collateral'], true); @endphp
    <div class="divide-y divide-gray-100">
        @forelse($owner->documents as $document)<x-paper-row :document="$document" :canCheck="$canCheck" :canDelete="$canDelete" />
        @empty<p class="py-3 text-sm text-gray-600">No documents yet.</p>@endforelse
    </div>
    @if($canAdd)
        <form method="POST" action="{{ route('documents.store', [$kind, $owner->id]) }}" enctype="multipart/form-data" class="space-y-3 pt-4 mt-1 border-t border-gray-100 no-print">
            @csrf
            <x-paper-drop label="Add papers" required />
            <div class="flex flex-wrap items-end gap-3"><div class="flex-1 min-w-[10rem]"><label class="form-label" for="doc_type_{{ $kind.$owner->id }}">What it is</label><x-form.select id="doc_type_{{ $kind.$owner->id }}" name="type" required>@foreach($types as $type)<option>{{ $type }}</option>@endforeach</x-form.select></div>
                <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-upload-simple"></i> Upload</button></div>
        </form>
    @endif
