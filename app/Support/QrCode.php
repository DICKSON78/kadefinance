<?php

namespace App\Support;

use InvalidArgumentException;

/** A QR code for a short text such as an address: bytes, versions 1 to 10, and a quarter of it may be damaged or dirty (level M). */
class QrCode
{
    private const TOTAL = [1 => 26, 44, 70, 100, 134, 172, 196, 242, 292, 346];

    private const REPAIR = [1 => 10, 16, 26, 18, 24, 16, 18, 22, 22, 26];

    private const BLOCKS = [1 => 1, 1, 1, 2, 2, 4, 4, 4, 5, 5];

    private const MIDDLES = [1 => [], [6, 18], [6, 22], [6, 26], [6, 30], [6, 34], [6, 22, 38], [6, 24, 42], [6, 26, 46], [6, 28, 50]];

    private int $size;

    /** @var array<int, array<int, bool>> Row => column => dark. */
    private array $dots = [];

    /** @var array<int, array<int, bool>> The dots that carry no text. */
    private array $fixed = [];

    private function __construct(private readonly int $version)
    {
        $this->size = $version * 4 + 17;
        $this->dots = $this->fixed = array_fill(0, $this->size, array_fill(0, $this->size, false));
    }

    /** @return array<int, array<int, bool>> */
    public static function dots(string $text): array
    {
        $version = 1;
        while ($version <= 10 && self::room($version) * 8 < 4 + ($version > 9 ? 16 : 8) + strlen($text) * 8) {
            $version++;
        }
        if ($version > 10) {
            throw new InvalidArgumentException('The text is too long for this QR code.');
        }

        $code = new self($version);
        $code->drawFixed();
        $code->drawText(self::withRepair(self::pack($text, $version), $version));

        $best = null;
        foreach (range(0, 7) as $mask) {
            $try = clone $code;
            $try->mask($mask);
            $try->drawFormat($mask);
            $score = $try->score();
            if ($best === null || $score < $best[0]) {
                $best = [$score, $try->dots];
            }
        }

        return $best[1];
    }

    /** The code as a picture inside the page, with the white edge a reader needs; a clear one stands on light paper that has room around it. */
    public static function picture(string $text, int $scale = 8, bool $isClear = false): string
    {
        $dots = self::dots($text);
        $edge = $isClear ? 0 : 2;
        $side = (count($dots) + 2 * $edge) * $scale;
        $image = imagecreate($side, $side);
        $light = imagecolorallocate($image, 255, 255, 255);
        if ($isClear) {
            imagecolortransparent($image, $light);
        }
        $dark = imagecolorallocate($image, 20, 24, 33);
        foreach ($dots as $y => $row) {
            foreach ($row as $x => $isDark) {
                if ($isDark) {
                    imagefilledrectangle($image, ($x + $edge) * $scale, ($y + $edge) * $scale, ($x + $edge + 1) * $scale - 1, ($y + $edge + 1) * $scale - 1, $dark);
                }
            }
        }

        return 'data:image/png;base64,'.base64_encode(Pictures::bytes(fn () => imagepng($image)));
    }

    private static function room(int $version): int
    {
        return self::TOTAL[$version] - self::REPAIR[$version] * self::BLOCKS[$version];
    }

    /** @return list<int> */
    private static function pack(string $text, int $version): array
    {
        $bits = '0100'.str_pad(decbin(strlen($text)), $version > 9 ? 16 : 8, '0', STR_PAD_LEFT);
        foreach (str_split($text) as $letter) {
            $bits .= str_pad(decbin(ord($letter)), 8, '0', STR_PAD_LEFT);
        }
        $room = self::room($version) * 8;
        $bits .= str_repeat('0', min(4, $room - strlen($bits)));
        $bits .= str_repeat('0', (8 - strlen($bits) % 8) % 8);
        $bytes = array_map(bindec(...), str_split($bits, 8));
        for ($pad = 0xEC; count($bytes) < $room / 8; $pad ^= 0xEC ^ 0x11) {
            $bytes[] = $pad;
        }

        return $bytes;
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private static function withRepair(array $bytes, int $version): array
    {
        $count = self::BLOCKS[$version];
        $repair = self::REPAIR[$version];
        $short = intdiv(self::TOTAL[$version], $count) - $repair;
        $longer = self::TOTAL[$version] % $count;
        $divisor = self::divisor($repair);
        $blocks = $repairs = [];
        for ($at = 0, $from = 0; $at < $count; $at++) {
            $length = $short + ($at >= $count - $longer ? 1 : 0);
            $blocks[] = $block = array_slice($bytes, $from, $length);
            $repairs[] = self::remainder($block, $divisor);
            $from += $length;
        }

        $out = [];
        for ($place = 0; $place <= $short; $place++) {
            foreach ($blocks as $block) {
                if (isset($block[$place])) {
                    $out[] = $block[$place];
                }
            }
        }
        for ($place = 0; $place < $repair; $place++) {
            foreach ($repairs as $block) {
                $out[] = $block[$place];
            }
        }

        return $out;
    }

    private static function times(int $a, int $b): int
    {
        $product = 0;
        for ($bit = 7; $bit >= 0; $bit--) {
            $product = ($product << 1) ^ (($product >> 7) * 0x11D);
            $product ^= (($b >> $bit) & 1) * $a;
        }

        return $product;
    }

    /** @return list<int> */
    private static function divisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; $i++) {
            for ($j = 0; $j < $degree; $j++) {
                $result[$j] = self::times($result[$j], $root) ^ ($result[$j + 1] ?? 0);
            }
            $root = self::times($root, 2);
        }

        return $result;
    }

    /**
     * @param  list<int>  $block
     * @param  list<int>  $divisor
     * @return list<int>
     */
    private static function remainder(array $block, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($block as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $at => $value) {
                $result[$at] ^= self::times($value, $factor);
            }
        }

        return $result;
    }

    private function fix(int $x, int $y, bool $dark): void
    {
        if ($x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size) {
            $this->dots[$y][$x] = $dark;
            $this->fixed[$y][$x] = true;
        }
    }

    private function drawFixed(): void
    {
        for ($i = 0; $i < $this->size; $i++) {
            $this->fix(6, $i, $i % 2 === 0);
            $this->fix($i, 6, $i % 2 === 0);
        }
        foreach ([[3, 3], [$this->size - 4, 3], [3, $this->size - 4]] as [$x, $y]) {
            for ($down = -4; $down <= 4; $down++) {
                for ($across = -4; $across <= 4; $across++) {
                    $far = max(abs($across), abs($down));
                    $this->fix($x + $across, $y + $down, $far !== 2 && $far !== 4);
                }
            }
        }
        $middles = self::MIDDLES[$this->version];
        $last = count($middles) - 1;
        foreach ($middles as $i => $x) {
            foreach ($middles as $j => $y) {
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $last) || ($i === $last && $j === 0)) {
                    continue;
                }
                for ($down = -2; $down <= 2; $down++) {
                    for ($across = -2; $across <= 2; $across++) {
                        $this->fix($x + $across, $y + $down, max(abs($across), abs($down)) !== 1);
                    }
                }
            }
        }
        $this->drawFormat(0);
        if ($this->version >= 7) {
            $rest = $this->version;
            for ($i = 0; $i < 12; $i++) {
                $rest = ($rest << 1) ^ (($rest >> 11) * 0x1F25);
            }
            $bits = $this->version << 12 | $rest;
            for ($i = 0; $i < 18; $i++) {
                $dark = (($bits >> $i) & 1) === 1;
                $this->fix($this->size - 11 + $i % 3, intdiv($i, 3), $dark);
                $this->fix(intdiv($i, 3), $this->size - 11 + $i % 3, $dark);
            }
        }
    }

    private function drawFormat(int $mask): void
    {
        // Level M is 00, so only the mask is left in the five bits.
        $rest = $mask;
        for ($i = 0; $i < 10; $i++) {
            $rest = ($rest << 1) ^ (($rest >> 9) * 0x537);
        }
        $bits = ($mask << 10 | $rest) ^ 0x5412;
        $dark = fn (int $i): bool => (($bits >> $i) & 1) === 1;
        for ($i = 0; $i <= 5; $i++) {
            $this->fix(8, $i, $dark($i));
        }
        $this->fix(8, 7, $dark(6));
        $this->fix(8, 8, $dark(7));
        $this->fix(7, 8, $dark(8));
        for ($i = 9; $i < 15; $i++) {
            $this->fix(14 - $i, 8, $dark($i));
        }
        for ($i = 0; $i < 8; $i++) {
            $this->fix($this->size - 1 - $i, 8, $dark($i));
        }
        for ($i = 8; $i < 15; $i++) {
            $this->fix(8, $this->size - 15 + $i, $dark($i));
        }
        $this->fix(8, $this->size - 8, true);
    }

    /** @param  list<int>  $bytes */
    private function drawText(array $bytes): void
    {
        $at = 0;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($step = 0; $step < $this->size; $step++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $y = (($right + 1) & 2) === 0 ? $this->size - 1 - $step : $step;
                    if (! $this->fixed[$y][$x] && $at < count($bytes) * 8) {
                        $this->dots[$y][$x] = (($bytes[$at >> 3] >> (7 - ($at & 7))) & 1) === 1;
                        $at++;
                    }
                }
            }
        }
    }

    private function mask(int $mask): void
    {
        for ($y = 0; $y < $this->size; $y++) {
            for ($x = 0; $x < $this->size; $x++) {
                $turn = match ($mask) {
                    0 => ($x + $y) % 2, 1 => $y % 2, 2 => $x % 3, 3 => ($x + $y) % 3,
                    4 => (intdiv($x, 3) + intdiv($y, 2)) % 2, 5 => $x * $y % 2 + $x * $y % 3,
                    6 => ($x * $y % 2 + $x * $y % 3) % 2, default => (($x + $y) % 2 + $x * $y % 3) % 2,
                };
                if ($turn === 0 && ! $this->fixed[$y][$x]) {
                    $this->dots[$y][$x] = ! $this->dots[$y][$x];
                }
            }
        }
    }

    /** Long runs, squares of one colour and too much dark make a code harder to read. */
    private function score(): float
    {
        $score = 0.0;
        $dark = 0;
        for ($a = 0; $a < $this->size; $a++) {
            foreach ([true, false] as $byRow) {
                $run = 0;
                $before = null;
                for ($b = 0; $b < $this->size; $b++) {
                    $dot = $byRow ? $this->dots[$a][$b] : $this->dots[$b][$a];
                    $run = $dot === $before ? $run + 1 : 1;
                    $before = $dot;
                    $score += $run === 5 ? 3 : ($run > 5 ? 1 : 0);
                }
            }
            for ($b = 0; $b < $this->size; $b++) {
                $dot = $this->dots[$a][$b];
                $dark += $dot ? 1 : 0;
                if ($a > 0 && $b > 0 && $dot === $this->dots[$a - 1][$b] && $dot === $this->dots[$a][$b - 1] && $dot === $this->dots[$a - 1][$b - 1]) {
                    $score += 3;
                }
            }
        }

        return $score + abs($dark / $this->size ** 2 - 0.5) * 200;
    }
}
