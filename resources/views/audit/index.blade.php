@extends('layouts.app')
@section('title', 'Audit desk - FedhaDesk')
@section('content')
@php
    use App\Support\Money;
    $asked = $checks->where('count', '>', 0); $high = $asked->where('risk', 'High'); $late = $open->filter->isLate();
    $tones = ['High' => 'red', 'Medium' => 'amber', 'Low' => 'blue'];
@endphp
<x-page-head title="Audit desk" subtitle="{{ $period->label() }}, every record gone through and not a sample">
    <x-slot:actions><a href="{{ route('audit.index', $period->query() + ['again' => 1]) }}" class="kade-btn kade-btn-outline"><i class="ph ph-arrows-clockwise"></i> Check again</a><a href="{{ route('audit.report', $period->query()) }}" data-look="pdf" data-look-url="{{ route('audit.report', $period->query()) }}" data-look-name="Audit report" class="kade-btn kade-btn-primary"><i class="ph ph-file-pdf"></i> Audit report</a></x-slot:actions>
</x-page-head>
<x-period-filter :period="$period" route="audit.index" />
<x-stat-cards :cards="[
    ['ph-magnifying-glass', 'To look into', number_format($asked->sum('count')), 'Found by '.$asked->count().' of '.$checks->count().' checks'],
    ['ph-warning', 'Serious', number_format($high->sum('count')), $high->isEmpty() ? 'Nothing serious was found' : 'In '.$high->count().' checks'],
    ['ph-flag', 'Open findings', number_format($open->count()), $late->count() ? $late->count().' past the day to answer' : ($open->where('status', 'Answered')->count().' answered, waiting for you')],
    ['ph-seal-check', 'Records', $seals ? ($seals['whole'] ? 'Untouched' : 'Changed') : 'Not sealed yet', $seals ? 'Looked at '.\Carbon\Carbon::parse($seals['at'])->format('d M Y H:i') : 'Seal them under Proof of Records'],
]" />
<div class="lg:columns-2 gap-4">
    @foreach($checks->groupBy('group', true) as $group => $rows)
    <section class="card mb-4 break-inside-avoid"><div class="card-header"><h2 class="font-semibold">{{ $group }}</h2>@php $found = $rows->sum('count'); @endphp<span class="badge badge-{{ $found ? 'gray' : 'green' }}">{{ $found ? number_format($found).' to look into' : 'All clear' }}</span></div>
        <ul class="divide-y divide-[#E8EBF3]">
            @foreach($rows as $key => $row)
            <li><a href="{{ route('audit.check', [$key] + $period->query()) }}" class="flex items-center gap-3 px-5 py-3.5 hover:bg-[#F4F6FB]">
                <i class="ph-fill {{ $row['count'] ? 'ph-warning-circle' : 'ph-check-circle' }} text-xl shrink-0" style="color:{{ $row['count'] ? ['High' => '#C8432B', 'Medium' => '#D08A1E', 'Low' => '#4E5186'][$row['risk']] : '#2F7D5B' }}" aria-hidden="true"></i>
                <span class="min-w-0 flex-1"><span class="block font-medium">{{ $row['title'] }}</span><span class="block text-sm text-gray-600">{{ $row['why'] }}</span></span>
                @if($row['count'])
                <span class="text-right shrink-0"><span class="badge badge-{{ $tones[$row['risk']] }}">{{ number_format($row['count']) }}</span>@if($row['amount'] > 0)<span class="block text-xs text-gray-600 tabular-nums mt-0.5">{{ Money::short($row['amount']) }}</span>@endif</span>
                @endif
            </a></li>
            @endforeach
        </ul></section>
    @endforeach
</div>
<p class="text-sm text-gray-600 mt-4">Checked {{ \Carbon\Carbon::parse($at)->format('d M Y H:i') }}. What is listed is a question to ask, not proof of wrong: look at the papers before you write a finding.</p>
@endsection
