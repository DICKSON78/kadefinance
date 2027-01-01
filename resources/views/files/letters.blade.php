@extends('layouts.app')
@section('title', 'Letters - FedhaDesk')
@section('content')
@include('partials.module-tabs', ['module' => 'files'])
<x-page-head title="Letters" subtitle="What came in, who answers it, and what went out"><x-slot:actions>
    @if($show !== 'written')@php $paper = route('files.register', ['kind' => $show === 'sent' ? 'letter_out' : 'letter_in']); @endphp<a href="{{ $paper }}" data-look="pdf" data-look-url="{{ $paper }}" data-look-name="Register of letters" class="kade-btn kade-btn-outline"><i class="ph ph-file-pdf"></i> Register</a>@endif
    @if($seesWritten)<a href="{{ route('letters.create') }}" class="kade-btn kade-btn-outline"><i class="ph ph-note-pencil"></i> Write a letter</a>@endif
    <button type="button" class="kade-btn kade-btn-primary" onclick="openModal('newFile')"><i class="ph ph-envelope-simple-open"></i> {{ $show === 'sent' ? 'Keep a letter sent' : 'A letter came in' }}</button></x-slot:actions></x-page-head>
<x-stat-cards :cards="$cards" />
<div class="flex flex-wrap gap-2 mb-4">@foreach(['received' => 'Received', 'sent' => 'Sent'] + ($seesWritten ? ['written' => 'Written in FedhaDesk'] : []) as $key => $name)<a href="{{ route('files.letters', ['show' => $key]) }}" class="kade-chip {{ $show === $key ? 'active' : '' }}">{{ $name }}</a>@endforeach</div>
@if($written)
<section class="card"><x-list-tools :rows="$written" /><div class="overflow-x-auto"><table class="kade-table"><thead><tr><th data-mark="ph-envelope-open">Letter</th><th>To</th><th>Signed by</th><th>Date</th><th></th></tr></thead><tbody>
    @forelse($written as $letter)<tr><td><a href="{{ route('letters.open', $letter) }}" class="font-semibold text-[#4E5186] hover:underline">{{ $letter->subject }}</a><span class="block text-xs text-gray-600">{{ $letter->letter_no }}</span></td><td>{{ $letter->receiver() }}</td><td>{{ $letter->signer?->name ?? $letter->signer_name ?? '–' }}</td><td class="whitespace-nowrap">{{ $letter->written_on->format('d M Y') }}</td>
        <td class="text-right"><button type="button" class="kade-icon-btn" data-look="pdf" data-look-url="{{ route('letters.show', $letter) }}" data-look-name="{{ $letter->letter_no }}" aria-label="Look at {{ $letter->letter_no }}"><i class="ph ph-eye"></i></button></td></tr>
    @empty<tr><td colspan="5"><x-empty icon="ph-envelope-open" title="No letter was signed yet" subtitle="Letters written and signed in FedhaDesk show here by themselves." /></td></tr>@endforelse</tbody></table></div>@if($written->hasPages())<div class="px-5 py-4">{{ $written->links() }}</div>@endif</section>
@else @include('files._table', ['isLetters' => true, 'emptyTitle' => $show === 'sent' ? 'No copy of a letter is kept' : 'No letter came in yet', 'emptyText' => $show === 'sent' ? 'Keep a copy of every letter that left the office on paper.' : 'Take a photo of the letter, say who answers it and by when.'])@endif
@include('files._new', ['cabinet' => null, 'kindNow' => $show === 'sent' ? 'letter_out' : 'letter_in', 'inCabinet' => null])
@endsection
