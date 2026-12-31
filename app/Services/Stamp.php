<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Support\Pictures;
use Carbon\CarbonInterface;

/** The round stamp of an institution: its own picture, or one drawn from its name with the day in the middle. */
class Stamp
{
    public const SETTING = 'letterhead';

    public const INKS = ['#1F3F8F' => 'Blue', '#6B2A8C' => 'Purple', '#A3262A' => 'Red', '#2F5D5B' => 'Green'];

    private const SIDE = 640;

    /** @return array{logo: ?string, stamp: ?string, ink: string, motto: ?string, address: ?string, contacts: ?string, footer: ?string, uses_stamp: bool} */
    public static function letterhead(int $institutionId): array
    {
        $saved = json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true);

        return array_merge(['logo' => null, 'stamp' => null, 'ink' => '#1F3F8F', 'motto' => null, 'address' => null, 'contacts' => null, 'footer' => null, 'uses_stamp' => true], is_array($saved) ? $saved : []);
    }

    /** Where the picture of the stamp for this day is kept, or null when the institution uses none. */
    public function path(Institution $institution, CarbonInterface $day): ?string
    {
        $head = self::letterhead($institution->id);
        if (! $head['uses_stamp']) {
            return null;
        }

        return $head['stamp'] ?? Pictures::store($this->draw($institution->name, (string) ($institution->phone ?: 'OFFICIAL STAMP'), $day->format('d M Y'), $head['ink']), 'letters/'.$institution->id, 'png');
    }

    /** Whether the institution gave a picture of its own stamp. */
    public static function isUploaded(int $institutionId): bool
    {
        return filled(self::letterhead($institutionId)['stamp']);
    }

    /**
     * No loan is approved or paid out by an institution whose agreements would go out without its stamp.
     *
     * @throws \DomainException
     */
    public static function ensureUploaded(int $institutionId): void
    {
        if (! self::isUploaded($institutionId)) {
            throw new \DomainException('The company stamp is not uploaded yet. A director uploads it under Settings, Logo and stamp, and then the loan can go on.');
        }
    }

    /** The uploaded stamp inside an agreement, a receipt or another paper that is printed. One made by the system is for letters only. */
    public static function onPaper(?Institution $institution): ?string
    {
        return $institution ? Pictures::data(self::letterhead($institution->id)['stamp']) : null;
    }

    /** @return string A PNG that is see-through where there is no ink. */
    public function draw(string $name, string $under, string $middle, string $ink): string
    {
        $side = self::SIDE;
        $centre = $side / 2;
        $image = imagecreatetruecolor($side, $side);
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagealphablending($image, true);
        [$red, $green, $blue] = sscanf($ink, '#%02x%02x%02x');
        $colour = imagecolorallocatealpha($image, $red, $green, $blue, 18);
        foreach ([[304, 9], [288, 3], [196, 4]] as [$radius, $thick]) {
            for ($more = 0; $more < $thick * 2; $more++) {
                imagearc($image, (int) $centre, (int) $centre, (int) (2 * $radius - $more), (int) (2 * $radius - $more), 0, 360, $colour);
            }
        }
        $this->bend($image, mb_strtoupper($name), 242, false, 246, 38, $colour);
        $this->bend($image, mb_strtoupper($under), 242, true, 96, 26, $colour);
        $font = $this->font();
        $size = 38;
        $box = imagettfbbox($size, 0, $font, mb_strtoupper($middle));
        imagettftext($image, $size, 0, (int) ($centre - ($box[2] - $box[0]) / 2), (int) ($centre + $size / 2), $colour, $font, mb_strtoupper($middle));
        foreach ([-52, 58] as $by) {
            imagefilledrectangle($image, (int) $centre - 120, (int) $centre + $by, (int) $centre + 120, (int) $centre + $by + 3, $colour);
        }
        foreach ([-242, 242] as $by) {
            imagettftext($image, 26, 0, (int) ($centre + $by - 12), (int) ($centre + 12), $colour, $font, '★');
        }

        return Pictures::bytes(fn () => imagepng(imagerotate($image, 7, imagecolorallocatealpha($image, 255, 255, 255, 127))));
    }

    /** Writes along a circle: over the top, or under the bottom so that it is still read from left to right. */
    private function bend(\GdImage $image, string $text, int $radius, bool $isUnder, int $most, float $size, int $colour): void
    {
        $font = $this->font();
        $wide = fn (string $letter, float $size): float => ($box = imagettfbbox($size, 0, $font, $letter.'I'))[2] - $box[0] - (($one = imagettfbbox($size, 0, $font, 'I'))[2] - $one[0]);
        $letters = mb_str_split(mb_substr($text, 0, 60));
        $angle = fn (float $size): float => array_sum(array_map(fn (string $letter) => rad2deg($wide($letter, $size) / $radius), $letters)) * 1.06;
        while ($angle($size) > $most && $size > 13) {
            $size--;
        }
        $at = ($isUnder ? 90 + $angle($size) / 2 : 270 - $angle($size) / 2);
        foreach ($letters as $letter) {
            $step = rad2deg($wide($letter, $size) / $radius) * 1.06;
            $middle = deg2rad($at + ($isUnder ? -$step / 2 : $step / 2));
            $turn = $isUnder ? 90 - rad2deg($middle) : 270 - rad2deg($middle);
            // The letter stands on its base line, half its height nearer the middle of the ring.
            $base = $radius + ($isUnder ? $size / 2 : -$size / 2);
            $half = $wide($letter, $size) / 2;
            $x = self::SIDE / 2 + $base * cos($middle) - $half * cos(deg2rad($turn));
            $y = self::SIDE / 2 + $base * sin($middle) + $half * sin(deg2rad($turn));
            imagettftext($image, $size, $turn, (int) round($x), (int) round($y), $colour, $font, $letter);
            $at += $isUnder ? -$step : $step;
        }
    }

    private function font(): string
    {
        return base_path('vendor/dompdf/dompdf/lib/fonts/DejaVuSans-Bold.ttf');
    }
}
