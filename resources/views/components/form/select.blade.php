@props(['icon' => null])

@php
    $classes = 'w-full appearance-none rounded-xl border border-gray-200 bg-white text-sm text-gray-900 outline-none transition-all duration-200 focus:ring-2 focus:ring-[#800020] focus:border-[#800020] py-3 pr-10 ' . ($icon ? 'pl-11' : 'pl-4');
@endphp

<div class="relative">
    @if($icon)
        <i class="fas {{ $icon }} absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
    @endif
    <select {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</select>
    <i class="fas fa-chevron-down absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none text-gray-400" style="font-size:.75rem"></i>
</div>