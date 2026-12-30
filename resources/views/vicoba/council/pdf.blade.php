@php
    $profile = $group->council_profile ?? [];
    $savings = $assessment['savings'];
    $words = ['met' => 'Met', 'missing' => 'Missing', 'not_met' => 'Not met', 'review' => 'Council decides'];
    $grades = ['good' => 'Good', 'fair' => 'Fair', 'weak' => 'Weak', 'none' => 'Not measured'];
    $members = $group->vicobaMembers->filter(fn ($member) => $member->is_active);
    $clients = $members->pluck('client')->filter();
    $ages = $clients->pluck('date_of_birth')->filter()->map(fn ($date) => $date->age);
    $used = collect($assessment['requirements'])->pluck('sources')->flatten()->unique()->values();
@endphp
<x-pdf.page title="Council loan report" :number="$group->name" :badge="$statuses[$assessment['status']]" :institution="$group->institution" :meta="['Group code' => $group->code, 'Requirements met' => $assessment['met'].' of '.count($assessment['requirements']), 'Date' => now()->format('d M Y')]">
<h3 style="margin-top:0">The group</h3>
<table class="itm">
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
        <tr><td style="width:28%;font-weight:600">{{ $label }}</td><td>{{ $text }}</td></tr>
    @endforeach
</table>

<h3>What the council asks for</h3>
<table class="itm">
    <thead><tr><th>Requirement</th><th>What is on record</th><th style="width:16%">Result</th><th style="width:8%">Source</th></tr></thead>
    <tbody>
        @foreach($assessment['requirements'] as $item)
            <tr>
                <td>{{ $item['label'] }}</td><td>{{ $item['detail'] }}</td>
                <td style="font-weight:700">{{ $words[$item['state']] }}</td>
                <td>{{ collect($item['sources'])->map(fn ($source) => $used->search($source) + 1)->implode(', ') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h3>How the group handles money</h3>
<table class="itm">
    <thead><tr><th>Measure</th><th>Counted from the group's books</th><th style="width:12%">Value</th><th style="width:16%">Grade</th></tr></thead>
    <tbody>
        @foreach($assessment['performance'] as $measure)
            <tr><td>{{ $measure['label'] }}</td><td>{{ $measure['detail'] }}</td><td>{{ $measure['value'] }}</td><td>{{ $grades[$measure['grade']] }}</td></tr>
        @endforeach
    </tbody>
</table>
<p class="quiet">The grades are FedhaDesk's own, not a council rule.</p>

<h3>Paying the loan back</h3>
<p class="txt">The group saves TZS {{ number_format($savings['monthly']) }} a month on average (last 6 months), or TZS {{ number_format($savings['yearly']) }} in 12 months at this pace.
    @if($savings['months']) The amount wanted equals {{ $savings['months'] }} months of that saving. @endif</p>

<h3>Sources</h3>
@foreach($used as $source)
    <p class="quiet">{{ $loop->iteration }}. {{ $sources[$source]['label'] }}: {{ $sources[$source]['url'] }}</p>
@endforeach

<x-pdf.signs :people="[['Chairperson', 'Name and signature'], ['Secretary', 'Name and signature'], ['Date', '']]" />
</x-pdf.page>
