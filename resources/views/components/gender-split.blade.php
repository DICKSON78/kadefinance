@props(['women', 'men', 'money' => false])
{{-- Women and men as parts of one bar, with the figures written out so it never relies on colour. --}}
@php
    $total = $women + $men;
    $share = $total > 0 ? round($women / $total * 100) : null;
    $format = fn ($value) => $money ? \App\Support\Money::short($value) : number_format($value);
@endphp
@if($share === null)
    <span class="text-sm text-gray-500">None</span>
@else
    <div {{ $attributes->merge(['class' => 'min-w-44']) }}>
        <div class="flex h-2 rounded-full overflow-hidden bg-[#F69872]" aria-hidden="true"><span class="bg-[#8FC1E3]" style="width:{{ $share }}%"></span></div>
        <div class="flex justify-between gap-4 text-xs text-gray-600 mt-1.5 tabular-nums"><span>Women {{ $format($women) }} ({{ $share }}%)</span><span>Men {{ $format($men) }}</span></div>
    </div>
@endif
