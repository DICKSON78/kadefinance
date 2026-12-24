@props(['title', 'percent', 'caption', 'color' => '#F69872'])
{{-- Pass null as the percent when there is nothing to measure yet. --}}
<section class="card p-4 text-center">
    <h2 class="font-semibold text-left mb-4">{{ $title }}</h2>
    <div class="donut mx-auto" style="--p:{{ min(100, (float) $percent) }};--ring:{{ $color }}"><span>{{ $percent === null ? '—' : $percent.'%' }}</span></div>
    <p class="text-sm text-gray-500 mt-3">{{ $caption }}</p>
    {{ $slot }}
</section>
