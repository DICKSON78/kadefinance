@props(['from' => null, 'to' => null, 'names' => ['from', 'to'], 'label' => 'Period', 'min' => null, 'max' => null, 'empty' => ['Any day', 'Any day']])
{{-- From one day to another, as one field: the calendar asks for the first day, then the last (resources/js/days.js). --}}
@php
    $day = fn ($one) => $one instanceof \DateTimeInterface ? $one->format('Y-m-d') : $one;
    $titles = ['From', 'To'];
@endphp
<div {{ $attributes->class('filter-range') }}>
    @if($label)<span class="form-label">{{ $label }}</span>@endif
    <div class="range" data-range role="group" aria-label="{{ $label ?: 'Period' }}">
        @foreach([$from, $to] as $at => $value)
            @if($at)<i class="ph ph-arrow-right" aria-hidden="true"></i>@endif
            <span><input type="date" id="{{ $names[$at] }}" name="{{ $names[$at] }}" value="{{ $day($value) }}" @if($min) min="{{ $day($min) }}" @endif @if($max) max="{{ $day($max) }}" @endif data-empty="{{ $empty[$at] }}" aria-label="{{ $titles[$at] }}"></span>
        @endforeach
    </div>
</div>
