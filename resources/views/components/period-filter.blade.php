@props(['period', 'route', 'keep' => [], 'params' => []])
{{-- Dates of a report. The slot takes its other filters; `keep` names the ones the quick choices must carry along. --}}
@php $dates = $period->query(); @endphp
<section class="card p-4 mb-4 no-print">
    <form method="GET" class="grid grid-cols-2 lg:flex lg:flex-wrap items-end gap-3">
        <div><label class="form-label" for="from">From</label><x-form.input type="date" id="from" name="from" value="{{ $dates['from'] }}" /></div>
        <div><label class="form-label" for="to">To</label><x-form.input type="date" id="to" name="to" value="{{ $dates['to'] }}" /></div>
        {{ $slot }}
        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-funnel"></i> Show</button>
    </form>
    <div class="flex flex-wrap items-center gap-2 mt-4">
        @foreach(\App\Support\ReportPeriod::choices() as $label => $choice)
            <a href="{{ route($route, $params + array_filter(request()->only($keep)) + $choice) }}" class="kade-chip {{ $choice === $dates ? 'active' : '' }}">{{ $label }}</a>
        @endforeach
    </div>
</section>
