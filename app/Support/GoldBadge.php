<?php

namespace App\Support;

/** The gold seal of a certificate: FedhaDesk around the top, the group around the foot and the mark in the middle. */
class GoldBadge
{
    private const SIDE = 1200;

    public static function picture(string $top, string $foot, string $middle): string
    {
        $image = imagecreatetruecolor(self::SIDE, self::SIDE);
        imagealphablending($image, false);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagealphablending($image, true);

        self::foil($image, 585, 28, [150, 104, 20], [255, 226, 130]);
        self::ring($image, 520, [255, 240, 190]);
        self::foil($image, 508, 0, [176, 124, 28], [250, 210, 104]);
        self::ring($image, 350, [122, 82, 14]);
        self::foil($image, 342, 0, [226, 178, 74], [255, 243, 200]);
        self::ring($image, 318, [170, 120, 30], 4);

        $mark = imagecreatefrompng(resource_path('certificates/bank.png'));
        imagecopyresampled($image, $mark, 480, 400, 0, 0, 240, 240, imagesx($mark), imagesy($mark));
        self::line($image, $middle, 46, 730);

        self::curve($image, mb_strtoupper($top), true);
        self::curve($image, mb_strtoupper($foot), false);
        self::star($image, 180);
        self::star($image, 0);

        $small = imagecreatetruecolor(600, 600);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $image, 0, 0, 0, 0, 600, 600, self::SIDE, self::SIDE);

        return 'data:image/png;base64,'.base64_encode(Pictures::bytes(fn () => imagepng($small)));
    }

    /**
     * A round of gold whose light turns with the angle, as metal does; with teeth the edge is a wave.
     *
     * @param  array{int, int, int}  $deep
     * @param  array{int, int, int}  $light
     */
    private static function foil(\GdImage $image, int $radius, int $teeth, array $deep, array $light): void
    {
        $centre = self::SIDE / 2;
        for ($step = 0; $step < 720; $step++) {
            $angle = $step / 2;
            $shine = (1 + cos(deg2rad($angle * 3 - 40))) / 2 * 0.75 + (1 + cos(deg2rad($angle * 7))) / 2 * 0.25;
            $colour = imagecolorallocate($image, ...array_map(fn (int $from, int $to): int => (int) round($from + ($to - $from) * $shine), $deep, $light));
            $points = [$centre, $centre];
            foreach ([$angle, $angle + 0.7] as $at) {
                $far = $teeth ? $radius - 16 + 16 * cos(deg2rad($at * $teeth)) : $radius;
                array_push($points, $centre + $far * cos(deg2rad($at)), $centre + $far * sin(deg2rad($at)));
            }
            imagefilledpolygon($image, array_map(fn (float|int $point): int => (int) round($point), $points), $colour);
        }
    }

    /** @param  array{int, int, int}  $colour */
    private static function ring(\GdImage $image, int $radius, array $colour, int $width = 9): void
    {
        $ink = imagecolorallocate($image, ...$colour);
        for ($i = 0; $i < $width * 2; $i++) {
            imagearc($image, self::SIDE / 2, self::SIDE / 2, $radius * 2 - $i, $radius * 2 - $i, 0, 360, $ink);
        }
    }

    private static function font(): string
    {
        return resource_path('fonts/poppins/Poppins-Bold.ttf');
    }

    private static function width(string $text, float $size): float
    {
        $box = imagettfbbox($size, 0, self::font(), $text);

        return $box[2] - $box[0];
    }

    /** Letters around the ring; a long name gets smaller letters instead of being cut. */
    private static function curve(\GdImage $image, string $text, bool $isTop): void
    {
        $size = 66.0;
        $gap = 6;
        // Letters are measured with a neighbour, since a space alone has no width.
        $widths = fn (float $size): array => array_map(fn (string $letter): float => self::width('H'.$letter.'H', $size) - self::width('HH', $size) + $gap, mb_str_split($text));
        // Text at the foot stands on the outer side of its line, so its line is further out.
        $line = fn (float $size): float => $isTop ? 429 - $size * 0.36 : 429 + $size * 0.36;
        while ($size > 22 && array_sum($widths($size)) / $line($size) > deg2rad(146)) {
            $size -= 2;
        }
        $each = $widths($size);
        $radius = $line($size);
        $angle = -array_sum($each) / $radius / 2;
        $ink = imagecolorallocate($image, 84, 52, 6);
        $centre = self::SIDE / 2;
        foreach (mb_str_split($text) as $at => $letter) {
            $middle = $angle + $each[$at] / $radius / 2;
            $angle += $each[$at] / $radius;
            $turn = $isTop ? $middle : -$middle;
            $half = ($each[$at] - $gap) / 2;
            // The start of the letter: from the middle of its place, half a letter back along the line.
            $x = $centre + $radius * sin($middle) - $half * cos($turn);
            $y = $centre + ($isTop ? -1 : 1) * $radius * cos($middle) - $half * sin($turn);
            imagettftext($image, $size, -rad2deg($turn), (int) round($x), (int) round($y), $ink, self::font(), $letter);
        }
    }

    private static function line(\GdImage $image, string $text, float $size, int $y): void
    {
        while ($size > 20 && self::width($text, $size) > 440) {
            $size -= 2;
        }
        imagettftext($image, $size, 0, (int) (self::SIDE / 2 - self::width($text, $size) / 2), $y, imagecolorallocate($image, 84, 52, 6), self::font(), $text);
    }

    private static function star(\GdImage $image, float $degrees): void
    {
        $x = self::SIDE / 2 + 429 * cos(deg2rad($degrees));
        $y = self::SIDE / 2 + 429 * sin(deg2rad($degrees));
        $points = [];
        for ($i = 0; $i < 10; $i++) {
            $far = $i % 2 ? 11 : 26;
            array_push($points, (int) round($x + $far * sin($i * M_PI / 5)), (int) round($y - $far * cos($i * M_PI / 5)));
        }
        imagefilledpolygon($image, $points, imagecolorallocate($image, 84, 52, 6));
    }
}
