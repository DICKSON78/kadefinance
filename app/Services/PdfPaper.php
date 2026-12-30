<?php

namespace App\Services;

use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/** Turns a view into a PDF. The look of the papers is in the component x-pdf.page. */
class PdfPaper
{
    /** @param  array<string, mixed>  $data */
    public static function render(string $view, array $data, string $orientation = 'portrait', string $size = 'A4'): string
    {
        // The library writes what it read from the font files here; its own folder is not ours to write in.
        $folder = storage_path('framework/cache/fonts');
        File::ensureDirectoryExists($folder);

        $pdf = new Dompdf([
            'defaultFont' => 'dejavu sans', 'fontDir' => $folder, 'fontCache' => $folder, 'chroot' => [resource_path('fonts')],
            // Poppins stands tall in its box; the ratio brings the lines as close as they are in the browser.
            'fontHeightRatio' => 0.76, 'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true,
        ]);
        $pdf->loadHtml(view($view, $data)->render());
        $pdf->setPaper($size, $orientation);
        $pdf->render();

        return (string) $pdf->output();
    }

    /** @param  array<string, mixed>  $data */
    public static function download(string $view, array $data, string $name, string $orientation = 'portrait', string $size = 'A4'): Response
    {
        return self::answer(self::render($view, $data, $orientation, $size), $name, 'attachment');
    }

    /** @param  array<string, mixed>  $data */
    public static function show(string $view, array $data, string $name, string $orientation = 'portrait', string $size = 'A4'): Response
    {
        return self::answer(self::render($view, $data, $orientation, $size), $name, 'inline');
    }

    private static function answer(string $pdf, string $name, string $as): Response
    {
        // A number such as LN/12 must not end the name of the file.
        $name = preg_replace('/[^\w.\-]+/', '_', $name);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "{$as}; filename=\"{$name}\""]);
    }
}
