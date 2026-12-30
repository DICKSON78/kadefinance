@props(['name' => '?', 'class' => '', 'photo' => null])

@php
    $name = trim((string) $name) ?: '?';
    // The same name has the same colour on every page; partials/table-marks counts the same way.
    $tone = collect(mb_str_split(mb_strtolower($name)))->reduce(fn (int $sum, string $letter, int $place) => $sum + mb_ord($letter) * ($place + 1), 0) % 8;
    $letter = mb_substr(preg_replace('/^((dr|mr|mrs|ms|miss|prof|eng|adv|rev|hon|capt)\b\.?\s+)+/i', '', $name) ?: $name, 0, 1);
@endphp

<div class="table-avatar avatar-{{ $tone }} {{ $class }}" title="{{ $name }}">
    @if($photo)<img src="{{ $photo }}" alt="" loading="lazy">@else{{ Str::upper($letter) }}@endif
</div>
