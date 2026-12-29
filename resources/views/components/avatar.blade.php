@props(['name' => '?', 'class' => '', 'tone' => 'gold', 'photo' => null])

@php
    $toneMap = [
        'brand' => 'background:#F4F5FB; color:#4E5186;',
        'gold'  => 'background:#5F6299; color:#ffffff;',
        'blue'  => 'background:rgba(59,130,246,0.12); color:#2563eb;',
        'green' => 'background:rgba(22,163,74,0.12); color:#16a34a;',
        'gray'  => 'background:#EDF0F9; color:#6b7280;',
    ];
    $style = $toneMap[$tone] ?? $toneMap['gold'];
@endphp

<div class="table-avatar {{ $class }}" style="{{ $style }}" title="{{ $name }}">
    @if($photo)<img src="{{ $photo }}" alt="" loading="lazy">@else{{ Str::upper(mb_substr($name, 0, 1)) }}@endif
</div>