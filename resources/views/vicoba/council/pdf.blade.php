@extends('layouts.plain')

@section('title', $group->name.' council loan report')

@section('content')
@php
    $profile = $group->council_profile ?? [];
    $savings = $assessment['savings'];
    $words = ['met' => 'Met', 'missing' => 'Missing', 'not_met' => 'Not met', 'review' => 'Council decides'];
    $colors = ['met' => '#15803d', 'missing' => '#b45309', 'not_met' => '#dc2626', 'review' => '#4E5186'];
    $grades = ['good' => 'Good', 'fair' => 'Fair', 'weak' => 'Weak', 'none' => 'Not measured'];
    $members = $group->vicobaMembers->filter(fn ($member) => $member->is_active);
    $clients = $members->pluck('client')->filter();
    $ages = $clients->pluck('date_of_birth')->filter()->map(fn ($date) => $date->age);
    $used = collect($assessment['requirements'])->pluck('sources')->flatten()->unique()->values();
@endphp
<style>
    h1 { font-size: 18px; margin: 0; color: #2F5D5B; }
    h2 { font-size: 13px; margin: 18px 0 6px; }
    p { font-size: 11px; margin: 3px 0; }
    td, th { vertical-align: top; }
</style>
<p>{{ $group->institution?->name }}</p>
<h1>{{ $group->name }}</h1>
<p>Council loan readiness report, {{ now()->format('d M Y') }}. Group code {{ $group->code }}.</p>
<p style="font-size:13px"><strong>{{ $statuses[$assessment['status']] }}:</strong> {{ $assessment['met'] }} of {{ count($assessment['requirements']) }} requirements met.</p>

<h2>The group</h2>
<table>
    @foreach([
        'Category' => $assessment['category'] ?? 'Not chosen',
        'Council and ward' => implode(', ', array_filter([$profile['council'] ?? null, $profile['ward'] ?? null])) ?: 'Not recorded',
        'Members' => $members->count().' active: '.$clients->where('gender', 'Female')->count().' women, '.$clients->where('gender', 'Male')->count().' men, '.$clients->where('has_disability', true)->count().' with a disability'.(($unasked = $clients->whereNull('has_disability')->count()) ? " ({$unasked} not asked)" : ''),
        'Ages' => $ages->isEmpty() ? 'Not recorded' : $ages->min().' to '.$ages->max().' years'.($ages->count() < $members->count() ? ' ('.($members->count() - $ages->count()).' not recorded)' : ''),
        'Saving together since' => $group->meetings->min('meeting_date')?->format('d M Y') ?? 'No meeting recorded',
        'Business' => $profile['activity'] ?? 'Not recorded',
        'Use of the loan' => $profile['loan_purpose'] ?? 'Not recorded',
        'Amount wanted' => $savings['requested'] ? 'TZS '.number_format($savings['requested']) : 'Not recorded',
    ] as $label => $text)
        <tr><td style="width:28%;color:#555">{{ $label }}</td><td>{{ $text }}</td></tr>
    @endforeach
</table>

<h2>What the council asks for</h2>
<table>
    <thead><tr><th>Requirement</th><th>What is on record</th><th style="width:16%">Result</th><th style="width:8%">Source</th></tr></thead>
    <tbody>
        @foreach($assessment['requirements'] as $item)
            <tr>
                <td>{{ $item['label'] }}</td><td>{{ $item['detail'] }}</td>
                <td style="color:{{ $colors[$item['state']] }};font-weight:bold">{{ $words[$item['state']] }}</td>
                <td>{{ collect($item['sources'])->map(fn ($source) => $used->search($source) + 1)->implode(', ') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h2>How the group handles money</h2>
<table>
    <thead><tr><th>Measure</th><th>Counted from the group's books</th><th style="width:12%">Value</th><th style="width:16%">Grade</th></tr></thead>
    <tbody>
        @foreach($assessment['performance'] as $measure)
            <tr><td>{{ $measure['label'] }}</td><td>{{ $measure['detail'] }}</td><td>{{ $measure['value'] }}</td><td>{{ $grades[$measure['grade']] }}</td></tr>
        @endforeach
    </tbody>
</table>
<p>The grades are KADEFinance's own, not a council rule.</p>

<h2>Paying the loan back</h2>
<p>The group saves TZS {{ number_format($savings['monthly']) }} a month on average (last 6 months), or TZS {{ number_format($savings['yearly']) }} in 12 months at this pace.
    @if($savings['months']) The amount wanted equals {{ $savings['months'] }} months of that saving. @endif</p>

<h2>Sources</h2>
@foreach($used as $source)
    <p>{{ $loop->iteration }}. {{ $sources[$source]['label'] }}: {{ $sources[$source]['url'] }}</p>
@endforeach

<table style="margin-top:28px">
    <tr><td style="border:none">Chairperson: ______________________</td><td style="border:none">Secretary: ______________________</td><td style="border:none">Date: ____________</td></tr>
</table>
@endsection
