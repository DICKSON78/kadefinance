@props(['name' => '?', 'class' => '', 'tone' => 'gold'])

@php
    $toneMap = [
        'brand' => 'background:rgba(47,93,91,0.1); color:#2F5D5B;',
        'gold'  => 'background:#5F6299; color:#ffffff;',
        'blue'  => 'background:rgba(59,130,246,0.12); color:#2563eb;',
        'green' => 'background:rgba(22,163,74,0.12); color:#16a34a;',
        'gray'  => 'background:#EDF0F9; color:#6b7280;',
    ];
    $style = $toneMap[$tone] ?? $toneMap['gold'];
@endphp

<div class="table-avatar {{ $class }}" style="{{ $style }}" title="{{ $name }}">
    {{ Str::upper(mb_substr($name, 0, 1)) }}
</div>