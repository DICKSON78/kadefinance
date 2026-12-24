@php
    // Fine waving lines like the ones engraved on banknotes: each line lies between two different waves.
    $waves = function (int $count, float $top, float $height, float $phase): array {
        return array_map(function (int $line) use ($count, $top, $height, $phase): string {
            $mix = $line / ($count - 1);
            $points = array_map(function (int $x) use ($mix, $top, $height, $phase): string {
                $upper = sin($x / 230 + $phase) * 0.6 + sin($x / 97 + $phase * 2) * 0.16;
                $lower = sin($x / 310 + $phase + 2.1) * 0.75 + cos($x / 140) * 0.12;

                return $x.' '.round($top + $height * ((1 - $mix) * $upper + $mix * $lower), 1);
            }, range(-200, 2120, 20));

            return 'M'.implode('L', $points);
        }, range(0, $count - 1));
    };
@endphp
<div class="backdrop no-print" aria-hidden="true">
    <i class="backdrop-glow"></i><i class="backdrop-glow"></i><i class="backdrop-glow"></i><i class="backdrop-glow"></i>
    <svg viewBox="0 0 1920 1000" preserveAspectRatio="xMidYMid slice">
        @foreach([['#5F6299', $waves(22, 330, 210, 0.4)], ['#D9703F', $waves(18, 720, 170, 2.6)]] as [$stroke, $lines])
            <g fill="none" stroke="{{ $stroke }}" stroke-width="1">@foreach($lines as $line)<path d="{{ $line }}"/>@endforeach</g>
        @endforeach
    </svg>
</div>
