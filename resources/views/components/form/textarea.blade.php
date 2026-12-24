@props(['icon' => null])

@php
    $classes = 'w-full rounded-lg border border-[#D0D5E3] bg-white text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8] py-2 ' . ($icon ? 'pl-11 pr-4' : 'px-3');
@endphp

@if($icon)
<div class="relative">
    <i class="ph {{ $icon }} absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
    <textarea {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</textarea>
</div>
@else
<textarea {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</textarea>
@endif