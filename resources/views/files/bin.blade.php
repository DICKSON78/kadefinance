@extends('layouts.app')
@section('title', 'Bin - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="Bin" subtitle="Files taken out of the cabinets. They wait here until you bring them back or delete them for good." />
<section class="card"><x-list-tools :rows="$files" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-file-text">File</th><th>Put in the bin</th><th>Why</th><th>Keep until</th><th></th></tr></thead><tbody>
    @forelse($files as $file)<tr><td><b class="font-semibold">{{ $file->shownName() }}</b><span class="block text-xs text-gray-600">{{ $file->number }}, {{ $file->cabinet->name }}</span></td><td class="whitespace-nowrap">{{ $file->deleted_at->format('d M Y') }}<span class="block text-xs text-gray-600">{{ $file->remover?->name }}</span></td><td>{{ $file->delete_reason ?: '–' }}</td><td class="whitespace-nowrap">{{ $file->keep_until?->format('d M Y') ?? '–' }}</td>
        <td><span class="flex justify-end gap-2"><form method="POST" action="{{ route('files.restore', $file->id) }}">@csrf<button type="submit" class="kade-btn kade-btn-outline kade-btn-xs">Bring back</button></form>@unless($file->keep_until?->gte(today()))<form method="POST" action="{{ route('files.purge', $file->id) }}" data-confirm="Delete {{ $file->title }} and its {{ $file->documents->count() }} scanned papers for good? They cannot be brought back.">@csrf @method('DELETE')<button type="submit" class="kade-btn kade-btn-danger kade-btn-xs">Delete for good</button></form>@endunless</span></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-trash" title="The bin is empty" subtitle="A file is never lost at once: it comes here first." /></td></tr>@endforelse</tbody></table></div>@if($files->hasPages())<div class="px-5 py-4">{{ $files->links() }}</div>@endif</section>
@endsection
