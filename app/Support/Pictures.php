<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Pictures of people, signatures, stamps and logos. Each is drawn anew before it is kept, so nothing that
 * was hidden in the file (a place, a script) stays, and it is stored under the hash of what it shows.
 */
class Pictures
{
    /** More dots than this would fill the memory while the picture is open. */
    private const MOST_DOTS = 40_000_000;

    /** @return list<string> */
    public static function rules(): array
    {
        return ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) min(5120, UploadedFile::getMaxFilesize() / 1024)];
    }

    /** A face, cut to a square. */
    public static function face(UploadedFile $file, string $folder, string $field): string
    {
        $image = self::open((string) $file->getContent(), $field);
        $turn = function_exists('exif_read_data') && $file->getMimeType() === 'image/jpeg' ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        $image = match ((int) $turn) {
            3 => imagerotate($image, 180, 0), 6 => imagerotate($image, -90, 0), 8 => imagerotate($image, 90, 0), default => $image,
        };
        $side = min(imagesx($image), imagesy($image));
        $square = imagecreatetruecolor(480, 480);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        // The face is nearer the top of a standing picture than its middle.
        imagecopyresampled($square, $image, 0, 0, intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 3), 480, 480, $side, $side);

        return self::store(self::bytes(fn () => imagejpeg($square, null, 86)), $folder, 'jpg');
    }

    /** A small copy for a list, or null when the picture cannot be read. */
    public static function thumb(string $contents): ?string
    {
        try {
            $image = self::small(self::open($contents, 'file'), 260, 260);
        } catch (ValidationException) {
            return null;
        }
        $paper = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($paper, 0, 0, imagecolorallocate($paper, 255, 255, 255));
        imagecopy($paper, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return self::bytes(fn () => imagejpeg($paper, null, 78));
    }

    /** Ink on paper: the paper becomes see-through and the empty edges go. Also takes a drawing as a data address. */
    public static function ink(UploadedFile|string $given, string $folder, string $field): string
    {
        $contents = $given instanceof UploadedFile ? (string) $given->getContent() : (string) base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $given), true);
        $image = self::small(self::open($contents, $field), 700, 700);
        [$width, $height] = [imagesx($image), imagesy($image)];
        [$left, $top, $right, $bottom] = [$width, $height, -1, -1];
        imagealphablending($image, false);
        imagesavealpha($image, true);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                $dot = imagecolorat($image, $x, $y);
                [$alpha, $red, $green, $blue] = [($dot >> 24) & 127, ($dot >> 16) & 255, ($dot >> 8) & 255, $dot & 255];
                $light = min($red, $green, $blue);
                // From light grey on it is paper; between ink and paper it fades.
                $clear = max($alpha, $light >= 225 ? 127 : ($light > 165 ? (int) (($light - 165) / 60 * 127) : 0));
                imagesetpixel($image, $x, $y, ($clear << 24) | ($red << 16) | ($green << 8) | $blue);
                if ($clear < 90) {
                    [$left, $top, $right, $bottom] = [min($left, $x), min($top, $y), max($right, $x), max($bottom, $y)];
                }
            }
        }
        if ($right - $left < 12 || $bottom - $top < 6) {
            throw ValidationException::withMessages([$field => 'Nothing can be seen on it. Use dark ink on white paper.']);
        }
        $cut = imagecrop($image, ['x' => $left, 'y' => $top, 'width' => $right - $left + 1, 'height' => $bottom - $top + 1]);
        imagesavealpha($cut, true);

        return self::store(self::bytes(fn () => imagepng($cut)), $folder, 'png');
    }

    public static function logo(UploadedFile $file, string $folder, string $field): string
    {
        $image = self::small(self::open((string) $file->getContent(), $field), 600, 300);
        imagesavealpha($image, true);

        return self::store(self::bytes(fn () => imagepng($image)), $folder, 'png');
    }

    public static function store(string $contents, string $folder, string $ending): string
    {
        $path = trim($folder, '/').'/'.hash('sha256', $contents).'.'.$ending;
        Storage::disk('local')->put($path, $contents);

        return $path;
    }

    /** The picture inside the page itself, for a PDF that may not fetch anything. */
    public static function data(?string $path): ?string
    {
        if (blank($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }

        return 'data:image/'.(str_ends_with($path, '.png') ? 'png' : 'jpeg').';base64,'.base64_encode((string) Storage::disk('local')->get($path));
    }

    /** A face cut to the shape of a passport photo, 35 by 45, inside the page itself. */
    public static function passport(?string $path): ?string
    {
        if (blank($path) || ! Storage::disk('local')->exists($path)) {
            return null;
        }
        try {
            $image = self::open((string) Storage::disk('local')->get($path), 'photo');
        } catch (ValidationException) {
            return null;
        }
        [$wide, $high] = [imagesx($image), imagesy($image)];
        $width = (int) min($wide, $high * 35 / 45);
        $height = (int) ($width * 45 / 35);
        $photo = imagecreatetruecolor(420, 540);
        imagefill($photo, 0, 0, imagecolorallocate($photo, 255, 255, 255));
        imagecopyresampled($photo, $image, 0, 0, intdiv($wide - $width, 2), intdiv($high - $height, 3), 420, 540, $width, $height);

        return 'data:image/jpeg;base64,'.base64_encode(self::bytes(fn () => imagejpeg($photo, null, 88)));
    }

    /** @param  callable(): mixed  $draw */
    public static function bytes(callable $draw): string
    {
        ob_start();
        $draw();

        return (string) ob_get_clean();
    }

    private static function open(string $contents, string $field): \GdImage
    {
        $about = @getimagesizefromstring($contents);
        $image = $about && $about[0] * $about[1] <= self::MOST_DOTS ? @imagecreatefromstring($contents) : false;
        if (! $image) {
            throw ValidationException::withMessages([$field => 'This picture cannot be read. Try a smaller JPG or PNG.']);
        }
        imagepalettetotruecolor($image);

        return $image;
    }

    private static function small(\GdImage $image, int $width, int $height): \GdImage
    {
        $scale = min(1, $width / imagesx($image), $height / imagesy($image));
        $new = imagecreatetruecolor(max(1, (int) (imagesx($image) * $scale)), max(1, (int) (imagesy($image) * $scale)));
        imagealphablending($new, false);
        imagefill($new, 0, 0, imagecolorallocatealpha($new, 255, 255, 255, 127));
        imagecopyresampled($new, $image, 0, 0, 0, 0, imagesx($new), imagesy($new), imagesx($image), imagesy($image));

        return $new;
    }
}
