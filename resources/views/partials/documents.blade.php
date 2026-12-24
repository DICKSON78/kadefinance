{{-- $kind loan|client|staff, $owner with its documents, $types, $canAdd, $canDelete --}}
<x-section icon="ph-folder-open" title="Documents" subtitle="Kept privately and opened only by signed-in staff">
    <div class="divide-y divide-gray-100">
        @forelse($owner->documents as $document)
            <div class="flex items-center gap-3 py-3">
                <i class="ph {{ str_ends_with(strtolower($document->name), '.pdf') ? 'ph-file-pdf' : (preg_match('/\.(jpe?g|png|webp)$/i', $document->name) ? 'ph-image' : 'ph-file-text') }} text-2xl" style="color:#4E5186;"></i>
                <div class="min-w-0 flex-1">
                    <a href="{{ route('documents.show', $document) }}" target="_blank" rel="noopener" class="font-semibold text-sm hover:underline" style="color:#4E5186;">{{ $document->type }}</a>
                    <p class="text-xs text-gray-600 truncate">{{ $document->name }}, {{ number_format(max(1, $document->size / 1024)) }} KB, {{ $document->created_at->format('d M Y') }}</p>
                </div>
                @if($canDelete)
                    <form method="POST" action="{{ route('documents.destroy', $document) }}" data-confirm="Delete {{ $document->type }}? The file cannot be brought back.">
                        @csrf @method('DELETE')
                        <button type="submit" class="kade-icon-btn kade-icon-btn-red" aria-label="Delete {{ $document->type }}"><i class="ph ph-trash"></i></button>
                    </form>
                @endif
            </div>
        @empty
            <p class="py-3 text-sm text-gray-600">No documents yet.</p>
        @endforelse
    </div>
    @if($canAdd)
        <form method="POST" action="{{ route('documents.store', [$kind, $owner->id]) }}" enctype="multipart/form-data" class="grid sm:grid-cols-[1fr_1.4fr_auto] gap-3 items-end pt-4 mt-1 border-t border-gray-100 no-print">
            @csrf
            <div><label class="form-label" for="doc_type">Type</label><x-form.select id="doc_type" name="type" required>@foreach($types as $type)<option>{{ $type }}</option>@endforeach</x-form.select></div>
            <div><label class="form-label" for="doc_file">File (at most {{ round(\App\Models\Document::maxKilobytes() / 1024, 1) }} MB)</label><x-form.input type="file" id="doc_file" name="file" accept=".{{ str_replace(',', ',.', \App\Models\Document::FILES) }}" required /></div>
            <button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-upload-simple"></i> Upload</button>
        </form>
    @endif
</x-section>
