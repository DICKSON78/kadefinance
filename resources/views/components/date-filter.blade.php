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
    $kept = array_filter(request()->only($keep));
@endphp
<section class="card p-4 mb-4 no-print">
    <form method="GET" action="{{ route($route) }}" class="grid grid-cols-2 lg:flex lg:flex-wrap items-end gap-3">
        {{ $slot }}
        @unless($asOf)
            <div><label class="form-label" for="from">From</label><x-form.input type="date" id="from" name="from" value="{{ $from }}" /></div>
        @endunless
        <div><label class="form-label" for="to">{{ $asOf ? 'As at' : 'To' }}</label><x-form.input type="date" id="to" name="to" value="{{ $to }}" /></div>
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>
    </form>
    <div class="flex flex-wrap items-center gap-2 mt-4">
        @foreach($choices as $label => $choice)
            <a href="{{ route($route, $kept + $choice) }}" class="kade-chip {{ $choice == $current || ($choice === [] && ! $from && (! $to || $to === $today->toDateString())) ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
</section>
