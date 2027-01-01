<?php

namespace App\Http\Controllers\Concerns;

use App\Services\PdfPaper;

/** Sends a list as a sheet or a paper, where the plan of the institution has it. */
trait SendsSheets
{
    protected function csvExport(array $headers, array $rows, string $filename)
    {
        $this->ensurePlanIncludes('csv_export', 'CSV exports');

        $output = "\xEF\xBB\xBF";
        $output .= implode(',', array_map(fn ($h) => $this->csvCell($h), $headers))."\n";
        foreach ($rows as $row) {
            $output .= implode(',', array_map(fn ($c) => $this->csvCell((string) $c), $row))."\n";
        }

        return response($output)->withHeaders([
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    protected function csvCell(string $value): string
    {
        $value = str_replace(["\r", "\n"], ' ', $value);
        // A name typed as a formula must open in a spreadsheet as text.
        if (preg_match('/^[=+@\t]|^-(?![\d.])/', $value)) {
            $value = "'".$value;
        }
        if (str_contains($value, ',') || str_contains($value, '"')) {
            $value = '"'.str_replace('"', '""', $value).'"';
        }

        return $value;
    }

    protected function pdfExport(string $view, array $data, string $filename)
    {
        $this->ensurePlanIncludes('pdf_reports', 'PDF returns');

        return PdfPaper::show($view, $data, $filename);
    }
}
