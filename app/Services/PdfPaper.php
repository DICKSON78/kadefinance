<?php

namespace App\Services;

use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;

/** Turns a view into a PDF. The look of the papers is in the component x-pdf.page. */
class PdfPaper
{
    /**
     * @param  array<string, mixed>  $data
     * @param  string|array{0: float, 1: float, 2: float, 3: float}  $size  A name, or points.
     * @param  ?\Closure(Dompdf): void  $after  Writes on the finished pages, such as how many there are.
     */
    public static function render(string $view, array $data, string $orientation = 'portrait', string|array $size = 'A4', ?\Closure $after = null): string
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
        $after && $after($pdf);

        return (string) $pdf->output();
    }

    /**
     * Shown in the preview of the system; ?download=1 sends it as a file.
     *
     * @param  array<string, mixed>  $data
     */
    public static function show(string $view, array $data, string $name, string $orientation = 'portrait', string $size = 'A4'): Response
    {
        return self::answer(self::render($view, $data, $orientation, $size), $name);
    }

    /**
     * A paper that binds (x-pdf.contract). Each page says how many there are, so that none can be taken out unseen.
     *
     * @param  array<string, mixed>  $data
     */
    public static function contract(string $view, array $data, string $name): Response
    {
        return self::answer(self::render($view, $data, after: function (Dompdf $pdf): void {
            $canvas = $pdf->getCanvas();
            $font = $pdf->getFontMetrics()->getFont('Poppins');
            $canvas->page_text($canvas->get_width() - 104, $canvas->get_height() - 39, 'Page {PAGE_NUM} of {PAGE_COUNT}', $font, 6.8, [.27, .27, .27]);
        }), $name);
    }

    public static function answer(string $pdf, string $name): Response
    {
        $as = request()->boolean('download') ? 'attachment' : 'inline';
        // A number such as LN/12 must not end the name of the file.
        $name = preg_replace('/[^\w.\-]+/', '_', $name);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "{$as}; filename=\"{$name}\""]);
    }
}
