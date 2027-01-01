@props(['route', 'from' => null, 'to' => null, 'asOf' => false, 'keep' => []])
{{-- Dates of an accounting report. With `as-of` it asks for one day; otherwise an empty "From" means from the first entry. --}}
@php
    $today = \Carbon\CarbonImmutable::today();
    $lastMonth = $today->subMonthNoOverflow();
    $choices = $asOf ? [
        'Today' => ['to' => $today->toDateString()],
        'End of last month' => ['to' => $lastMonth->endOfMonth()->toDateString()],
        'End of last year' => ['to' => $today->subYear()->endOfYear()->toDateString()],
    ] : [
        'All time' => [],
        'This month' => ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->toDateString()],
        'Last month' => ['from' => $lastMonth->startOfMonth()->toDateString(), 'to' => $lastMonth->endOfMonth()->toDateString()],
        'This year' => ['from' => $today->startOfYear()->toDateString(), 'to' => $today->toDateString()],
    ];
    $current = array_filter(['from' => $from, 'to' => $to]);
    // On the first days of a year several choices mean the same dates; only the first of them is lit.
    $lit = collect($choices)->search(fn ($choice) => $choice == $current || ($choice === [] && ! $from && (! $to || $to === $today->toDateString())));
    $kept = array_filter(request()->only($keep));
@endphp
<section class="card filter-card no-print">
    <form method="GET" action="{{ route($route) }}" class="filters">
        @if($asOf)
            <div class="filter-day"><label class="form-label" for="to">As at</label><x-form.input type="date" id="to" name="to" value="{{ $to }}" /></div>
        @else
            <x-range :from="$from" :to="$to" :empty="['The beginning', 'Today']" />
        @endif
        {{ $slot }}
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>
    </form>
    <div class="filter-chips">
        @foreach($choices as $label => $choice)
            <a href="{{ route($route, $kept + $choice) }}" class="kade-chip {{ $label === $lit ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
</section>
