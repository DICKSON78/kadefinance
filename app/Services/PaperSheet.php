<?php

namespace App\Services;

use App\Models\Document;
use App\Models\OfficePaper;
use App\Models\OfficePaperStep;
use App\Support\Docx;
use App\Support\Pictures;
use App\Support\QrCode;
use Dompdf\Dompdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** Turns a written paper into a PDF or a Word file. */
class PaperSheet
{
    /** Names of fonts on the screen => fonts that the PDF has. */
    private const IN_PDF = ['Poppins' => 'Poppins', 'Arial' => 'Helvetica', 'Times New Roman' => 'Times-Roman', 'Courier New' => 'Courier', 'DejaVu Sans' => 'DejaVu Sans'];

    public function pdf(OfficePaper $paper): string
    {
        $look = $paper->look();
        [$wide, $high] = OfficePaper::SIZES[$look['size']] ?? OfficePaper::SIZES['A4'];
        $point = 72 / 25.4;
        $paper->loadMissing(['institution', 'steps', 'author', 'fromDepartment', 'toDepartment']);
        $pictures = $this->pictures($paper);
        $html = (string) preg_replace_callback('#src="[^"]*/pictures/(\d+)"#', fn (array $match): string => 'src="'.($pictures[(int) $match[1]] ?? '').'"', (string) $paper->html);
        $html = (string) preg_replace_callback('#<img[^>]*src="[^"]*/ink"[^>]*>#', fn (array $match): string => ($ink = Pictures::data($paper->inkFor(auth()->user()))) ? (string) preg_replace('#src="[^"]*"#', 'src="'.$ink.'"', $match[0]) : '', $html);
        foreach (self::IN_PDF as $name => $font) {
            $html = (string) preg_replace('/font-family:\s*["\']?'.preg_quote($name, '/').'["\']?(?=[;"])/i', "font-family:{$font}", str_replace('&quot;', "'", $html));
        }
        $attached = $paper->attachments()->get()->reject(fn (Document $one): bool => str_contains((string) $paper->html, "/pictures/{$one->id}\""))->values();
        $signed = $paper->stages()->where('status', OfficePaperStep::SIGNED)->values();

        return PdfPaper::render('files.written.pdf', [
            'paper' => $paper, 'look' => $look, 'html' => $html, 'font' => self::IN_PDF[$look['font']] ?? 'Poppins', 'head' => Stamp::letterhead($paper->institution_id), 'signed' => $signed,
            'attached' => $attached, 'shown' => $attached->filter(fn (Document $one): bool => $one->look() === 'image')->mapWithKeys(fn (Document $one): array => [$one->id => $this->shrunk($one)])->filter(),
            'qr' => $paper->check_code ? QrCode::picture(route('letters.check', ['code' => $paper->check_code])) : null,
        ], $look['orientation'], [0, 0, $wide * $point, $high * $point], fn (Dompdf $pdf) => $this->pageNumbers($pdf, $look));
    }

    public function showPdf(OfficePaper $paper): Response
    {
        return PdfPaper::answer($this->pdf($paper), $paper->number.'.pdf');
    }

    public function word(OfficePaper $paper): string
    {
        $pictures = $paper->documents()->get()->keyBy('id');
        $ink = $paper->inkFor(auth()->user());

        return Docx::write((string) $paper->html, $paper->look() + ['title' => $paper->title, 'author' => $paper->author->name ?? '', 'head' => $paper->look()['letterhead'] ? $this->headLines($paper) : []], function (string $src) use ($pictures, $ink): ?string {
            if (str_ends_with($src, '/ink')) {
                return $ink && Storage::disk('local')->exists($ink) ? (string) Storage::disk('local')->get($ink) : null;
            }
            $one = preg_match('#/pictures/(\d+)$#', $src, $match) ? $pictures->get((int) $match[1]) : null;

            return $one && Storage::disk('local')->exists($one->path) ? (string) Storage::disk('local')->get($one->path) : null;
        });
    }

    /** @return list<string> */
    private function headLines(OfficePaper $paper): array
    {
        $head = Stamp::letterhead($paper->institution_id);
        $home = $paper->institution;

        return array_values(array_filter([$home->name, $head['motto'], str_replace("\n", ', ', trim((string) ($head['address'] ?: $home->address))), str_replace("\n", ', ', trim((string) ($head['contacts'] ?: implode("\n", array_filter([$home->phone, $home->email])))))]));
    }

    /** @return array<int, string> Number of the picture => the picture inside the page itself. */
    private function pictures(OfficePaper $paper): array
    {
        preg_match_all('#/pictures/(\d+)"#', (string) $paper->html, $used);

        return $paper->documents()->whereIn('id', $used[1])->get()->mapWithKeys(fn (Document $one): array => [$one->id => (string) Pictures::data($one->path)])->all();
    }

    /** An attached photo as large as a page needs, or null when it cannot be read. */
    private function shrunk(Document $one): ?string
    {
        if (! Storage::disk('local')->exists($one->path)) {
            return null;
        }
        if ($one->type === OfficePaper::PASSPORT) {
            return Pictures::passport($one->path);
        }
        $small = Pictures::forPage((string) Storage::disk('local')->get($one->path));

        return $small ? 'data:image/jpeg;base64,'.base64_encode($small) : null;
    }

    /** @param  array<string, mixed>  $look */
    private function pageNumbers(Dompdf $pdf, array $look): void
    {
        if (! in_array($look['numbers'], ['of', 'plain'], true)) {
            return;
        }
        $words = $look['numbers'] === 'of' ? ($look['language'] === 'sw' ? 'Ukurasa {PAGE_NUM} kati ya {PAGE_COUNT}' : 'Page {PAGE_NUM} of {PAGE_COUNT}') : '{PAGE_NUM}';
        $canvas = $pdf->getCanvas();
        $font = $pdf->getFontMetrics()->getFont('helvetica');
        $width = $pdf->getFontMetrics()->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], '8', $words), $font, 8);
        $canvas->page_text(($canvas->get_width() - $width) / 2, $canvas->get_height() - max(20, $look['bottom'] * 72 / 25.4 * 0.42), $words, $font, 8, [.35, .35, .35]);
    }
}
