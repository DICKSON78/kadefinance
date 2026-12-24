@props(['value', 'inverse' => false])
{{-- Change against the period before, in words and an arrow so it never relies on colour. --}}
@if($value === null)
    <span class="text-xs text-gray-500">no earlier data</span>
@elseif($value == 0)
    <span class="text-xs text-gray-500">no change</span>
@else
    <span class="inline-flex items-center gap-0.5 text-xs whitespace-nowrap {{ ($value > 0) !== $inverse ? 'text-green-700' : 'text-red-600' }}">
        <i class="ph {{ $value > 0 ? 'ph-arrow-up' : 'ph-arrow-down' }}"></i>{{ abs($value) }}%<span class="sr-only">{{ $value > 0 ? ' up' : ' down' }}</span>
    </span>
@endif
