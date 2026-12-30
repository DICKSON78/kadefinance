{{-- The engraved lines of a banknote, as inside the system, for a section of the website. $tones: colours of the two bands. --}}
@php
    $waves = fn (int $count, float $top, float $height, float $phase): array => array_map(function (int $line) use ($count, $top, $height, $phase): string {
        $mix = $line / ($count - 1);

        return 'M'.implode('L', array_map(fn (int $x): string => $x.' '.round($top + $height * ((1 - $mix) * (sin($x / 230 + $phase) * 0.6 + sin($x / 97 + $phase * 2) * 0.16) + $mix * (sin($x / 310 + $phase + 2.1) * 0.75 + cos($x / 140) * 0.12)), 1), range(-200, 2120, 30)));
    }, range(0, $count - 1));
    [$one, $two] = $tones ?? ['#5F6299', '#D9703F'];
@endphp
<div class="lines" data-rest aria-hidden="true">
    @if($glow ?? true)<i></i><i></i>@endif
    <svg viewBox="0 0 1920 1000" preserveAspectRatio="xMidYMid slice">
        @foreach([[$one, $waves(20, 300, 210, $phase ?? 0.4)], [$two, $waves(16, 740, 170, ($phase ?? 0.4) + 2.2)]] as [$stroke, $paths])
            <g fill="none" stroke="{{ $stroke }}" stroke-width="1.1">@foreach($paths as $path)<path d="{{ $path }}"/>@endforeach</g>
        @endforeach
    </svg>
</div>
