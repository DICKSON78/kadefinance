@props(['icon' => null])

@php
    $classes = 'w-full rounded-xl border border-gray-200 bg-white text-sm text-gray-900 placeholder-gray-400 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] py-3 ' . ($icon ? 'pl-11 pr-4' : 'px-4');
@endphp

@if($icon)
<div class="relative">
    <i class="fas {{ $icon }} absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
    <textarea {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</textarea>
</div>
@else
<textarea {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</textarea>
@endif