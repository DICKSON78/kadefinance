@extends('layouts.app')
@section('title', 'Papers in other apps - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="In other apps" subtitle="Papers kept with employees, loans, clients and suppliers. They stay there; here you find them." />
@if($papers)
<div class="flex flex-wrap gap-2 mb-4">@foreach($places as $key => [$name, $icon])<a href="{{ route('files.elsewhere', ['in' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}"><i class="ph {{ $icon }}"></i> {{ $name }} <b>{{ number_format($many[$key]) }}</b></a>@endforeach</div>
<section class="card"><x-list-tools :rows="$papers" placeholder="Name of the paper, or what it is" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-file-text">Paper</th><th>Whose</th><th>Added</th><th>By</th><th></th></tr></thead><tbody>
    @forelse($papers as $paper)@php [$whose, $link] = \App\Services\OfficeElsewhere::whose($paper); @endphp<tr><td><b class="font-semibold">{{ $paper->type }}</b><span class="block text-xs text-gray-600 truncate max-w-xs">{{ $paper->name }}</span></td><td>@if($link)<a href="{{ $link }}" class="text-[#4E5186] font-medium hover:underline">{{ $whose }}</a>@else{{ $whose }}@endif</td><td class="whitespace-nowrap">{{ $paper->created_at->format('d M Y') }}</td><td>{{ $paper->author?->name ?? '–' }}</td>
        <td class="text-right">@if($paper->look() === 'file')<a href="{{ route('documents.show', [$paper, 'download' => 1]) }}" class="kade-icon-btn" aria-label="Download {{ $paper->name }}"><i class="ph ph-download-simple"></i></a>@else<button type="button" class="kade-icon-btn" data-look="{{ $paper->look() }}" data-look-url="{{ route('documents.show', $paper) }}" data-look-name="{{ $paper->type }}, {{ $whose }}" aria-label="Look at {{ $paper->type }}"><i class="ph ph-eye"></i></button>@endif</td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-files" title="No paper is kept there yet" subtitle="Papers added in that app show here by themselves." /></td></tr>@endforelse</tbody></table></div>@if($papers->hasPages())<div class="px-5 py-4">{{ $papers->links() }}</div>@endif</section>
@else<section class="card"><x-empty icon="ph-squares-four" title="No other app keeps papers for you" subtitle="It follows what your role may open." /></section>@endif
@endsection
