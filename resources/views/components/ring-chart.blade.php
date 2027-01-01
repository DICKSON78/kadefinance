{{-- Parts of one whole as a ring, with the figures beside their colours. `parts` are [label, amount, color]; `middle` and `under` stand inside the ring. --}}
@props(['title', 'parts', 'middle', 'under' => null, 'empty' => 'Nothing to show yet'])
@php
    $total = (float) collect($parts)->sum(fn (array $part) => max(0, $part[1]));
    $share = fn (float $amount): float => $total > 0 ? max(0, $amount) / $total * 100 : 0.0;
    $many = collect($parts)->filter(fn (array $part) => $part[1] > 0)->count() > 1;
    $from = 0.0;
@endphp
<div {{ $attributes->class('ring-chart') }}>
    <div class="ring-face">
        <svg viewBox="0 0 42 42" role="img" aria-label="{{ $title }}: {{ collect($parts)->map(fn (array $part) => $part[0].' '.number_format($share($part[1]), 1).'%')->implode(', ') }}">
            <circle cx="21" cy="21" r="15.9155" />
            @foreach($parts as [$label, $amount, $color])
                @continue($share($amount) <= 0)
                {{-- A thin line between two parts, and even the smallest part can be seen. --}}
                <circle cx="21" cy="21" r="15.9155" stroke="{{ $color }}" stroke-dasharray="{{ round(max(0.8, $share($amount) - ($many ? 0.7 : 0)), 3) }} 100" stroke-dashoffset="{{ round(-$from, 3) }}"><title>{{ $label }}: TZS {{ number_format($amount) }}</title></circle>
                @php $from += $share($amount); @endphp
            @endforeach
        </svg>
        <div><strong>{{ $middle }}</strong>@if($under)<span>{{ $under }}</span>@endif</div>
    </div>
    <ul>
        @foreach($parts as [$label, $amount, $color])
            @if($amount > 0)<li><i style="background:{{ $color }}"></i><span>{{ $label }}</span><b>{{ number_format($amount) }}</b><em>{{ number_format($share($amount), 1) }}%</em></li>@endif
        @endforeach
        @if($total <= 0)<li><span class="col-span-4">{{ $empty }}</span></li>@endif
    </ul>
    {{ $slot }}
</div>
