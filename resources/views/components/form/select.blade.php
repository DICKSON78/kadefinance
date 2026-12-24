@props(['icon' => null])

@php
    $classes = 'w-full appearance-none rounded-lg border border-[#D0D5E3] bg-white text-sm text-gray-900 outline-none transition-all duration-200 focus:ring-3 focus:ring-[#6E72A8]/15 focus:border-[#6E72A8] py-2 pr-10 ' . ($icon ? 'pl-11' : 'pl-3');
@endphp

<div class="relative">
    @if($icon)
        <i class="ph {{ $icon }} absolute left-3.5 top-1/2 -translate-y-1/2 w-5 text-gray-400 pointer-events-none"></i>
    @endif
    <select {{ $attributes->merge(['class' => $classes]) }}>{{ $slot }}</select>
    <i class="ph ph-caret-down absolute right-3.5 top-1/2 -translate-y-1/2 pointer-events-none text-gray-400" style="font-size:.75rem"></i>
</div>