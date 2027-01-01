@extends('layouts.app')

@section('title', 'Quarterly report - FedhaDesk')

@section('content')
@include('partials.module-tabs', ['module' => 'vicoba', 'vicobaGroup' => null])
<x-page-head title="Quarterly report" subtitle="Every group sends this to the Bank of Tanzania or the council it chose, each quarter (GN 678 of 2019, regulation 21)"><x-slot:actions>@include('vicoba._picker', ['one' => true])
    @if($group)<form method="GET" class="no-print">@if(request('group'))<input type="hidden" name="group" value="{{ request('group') }}">@endif<x-form.select name="quarter" aria-label="Quarter">@for($ago = 0; $ago < 8; $ago++)@php $one = today()->toImmutable()->startOfQuarter()->subMonthsNoOverflow($ago * 3); @endphp<option value="{{ $one->year }}-{{ $one->quarter }}" @selected($one->isSameDay($start))>{{ $one->format('M') }} to {{ $one->endOfQuarter()->format('M Y') }}</option>@endfor</x-form.select></form>
    <a href="{{ request()->fullUrlWithQuery(['view' => 'pdf']) }}" data-look="pdf" data-look-url="{{ request()->fullUrlWithQuery(['view' => 'pdf']) }}" data-look-name="Quarterly report of {{ $group->name }}" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> PDF</a>
    @if($report['end']->isPast() && $start->year.'-'.$start->quarter > (string) $group->quarter_sent)<form method="POST" action="{{ route('vicoba.quarter.sent', $group) }}" class="no-print">@csrf @method('PUT')<input type="hidden" name="quarter" value="{{ $start->year }}-{{ $start->quarter }}"><button type="submit" class="kade-btn kade-btn-outline"><i class="ph ph-paper-plane-tilt"></i> Mark as sent</button></form>@elseif($report['end']->isPast())<span class="badge badge-green">Sent</span>@endif @endif</x-slot:actions></x-page-head>
@if(! $group) @include('vicoba._none') @else
@if($report['end']->isFuture())<p class="notice notice-info mb-4">This quarter ends on {{ $report['end']->format('d M Y') }}, so the figures will still change.</p>@endif
<section class="card p-5 overflow-x-auto [&_h3]:font-semibold [&_h3]:mt-6 [&_h3]:mb-2 [&_h3:first-child]:mt-0">@include('vicoba._quarter', ['legal' => app(\App\Services\VicobaPapers::class)->legalName($group)])</section>
@endif
@endsection
