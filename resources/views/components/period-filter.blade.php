@props(['period', 'route', 'keep' => [], 'params' => []])
{{-- On the first days of a year several choices mean the same dates; only the first of them is lit. --}}
{{-- Dates of a report. The slot takes its other filters; `keep` names the ones the quick choices must carry along. --}}
@php $dates = $period->query(); $lit = array_search($dates, \App\Support\ReportPeriod::choices()); @endphp
<section class="card filter-card no-print">
    <form method="GET" class="filters">
        <x-range :from="$dates['from']" :to="$dates['to']" />
        {{ $slot }}
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>
    </form>
    <div class="filter-chips">
        @foreach(\App\Support\ReportPeriod::choices() as $label => $choice)
            <a href="{{ route($route, $params + array_filter(request()->only($keep)) + $choice) }}" class="kade-chip {{ $label === $lit ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
</section>
