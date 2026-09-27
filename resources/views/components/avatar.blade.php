@props(['name' => '?', 'class' => '', 'tone' => 'gold'])

@php
    $toneMap = [
        'brand' => 'background:rgba(128,0,32,0.1); color:#800020;',
        'gold'  => 'background:linear-gradient(135deg,#e8b44c,#bd7a1f); color:#431128;',
        'blue'  => 'background:rgba(59,130,246,0.12); color:#2563eb;',
        'green' => 'background:rgba(22,163,74,0.12); color:#16a34a;',
        'gray'  => 'background:#f0eeea; color:#6b7280;',
    ];
    $style = $toneMap[$tone] ?? $toneMap['gold'];
@endphp

<div class="table-avatar {{ $class }}" style="{{ $style }}" title="{{ $name }}">
    {{ Str::upper(mb_substr($name, 0, 1)) }}
</div>