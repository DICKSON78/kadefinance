@extends('layouts.app')
@section('title', 'Letters - FedhaDesk')
@section('content')
@php use App\Http\Controllers\LetterController; use App\Models\Letter; $isFiltered = array_filter($filter) !== []; @endphp
<div class="ltr">@include('letters._side')
<section class="card ltr-main"><header class="ltr-head"><h1>{{ LetterController::FOLDERS[$folder][0] }}</h1>
    <form method="GET" class="ltr-filter" role="search" @submit="$el.querySelectorAll('input,select').forEach(one => one.disabled = ! one.value)" x-data>@if($folder !== 'all')<input type="hidden" name="folder" value="{{ $folder }}">@endif
        <div class="mail-search"><i class="ph ph-magnifying-glass"></i><input type="search" name="q" value="{{ $filter['q'] ?? '' }}" placeholder="Number, subject or name" aria-label="Search letters"></div>
        <select name="template" class="kade-input" aria-label="Kind of letter" @change="$el.form.requestSubmit()"><option value="">All kinds</option>@foreach($templates as $one)<option value="{{ $one->id }}" @selected(($filter['template'] ?? null) == $one->id)>{{ $one->name }}</option>@endforeach</select>
        <input type="date" name="since" value="{{ $filter['since'] ?? '' }}" class="kade-input" aria-label="From day" title="From day" @change="$el.form.requestSubmit()"><input type="date" name="until" value="{{ $filter['until'] ?? '' }}" class="kade-input" aria-label="To day" title="To day" @change="$el.form.requestSubmit()">
        @if($isFiltered)<a href="{{ route('letters.index', $folder === 'all' ? [] : ['folder' => $folder]) }}" class="kade-btn kade-btn-outline kade-btn-sm">Clear</a>@endif</form></header>
    @if($letters->isEmpty())<x-empty icon="ph-envelope-open" :title="$isFiltered ? 'Nothing found' : 'No letters here'" :subtitle="$isFiltered ? 'Try other words or days.' : 'Press New letter to write one.'" />
    @else<div class="overflow-x-auto"><table class="kade-table"><thead><tr><th>Letter</th><th>To</th><th>Signed by</th><th>Date</th><th>Status</th><th></th></tr></thead><tbody>
    @foreach($letters as $letter)<tr><td><a href="{{ route('letters.open', $letter) }}" class="font-medium hover:underline">{{ $letter->subject }}</a><p class="text-xs text-gray-600">{{ $letter->letter_no }}{{ $letter->template ? ', '.$letter->template->name : '' }}</p></td>
        <td>{{ $letter->receiver() }}</td><td>{{ $letter->signer_name ?: $letter->signer?->name ?? '–' }}</td><td class="whitespace-nowrap">{{ $letter->written_on->format('d M Y') }}</td>
        <td><span class="badge badge-{{ Letter::TONES[$letter->status] }}">{{ $letter->status === Letter::WAITING ? 'To be signed' : $letter->status }}</span>@if($letter->emailed_at) <i class="ph ph-paper-plane-tilt text-gray-600" title="Sent {{ $letter->emailed_at->format('d M Y H:i') }}"></i>@endif</td>
        <td class="text-right whitespace-nowrap">@if($letter->isSigned())<a href="{{ route('letters.show', $letter) }}" target="_blank" rel="noopener" class="kade-icon-btn" title="PDF" aria-label="PDF of {{ $letter->letter_no }}"><i class="ph ph-file-pdf"></i></a>@endif</td></tr>@endforeach
    </tbody></table></div><div class="p-4">{{ $letters->links() }}</div>@endif</section></div>
@endsection
