<?php

namespace App\Services\Mail;

use App\Models\MailFile;

/** Lays out Word, Excel and text files as a simple page, so they can be read without downloading. Only their words and tables. */
class FilePreview
{
    private const LARGEST_PART = 20_000_000;

    private const ROWS = 500;

    private const COLUMNS = 40;

    /** @return string HTML that is safe to show: every word is escaped here. */
    public function page(MailFile $file): string
    {
        $ending = strtolower(pathinfo($file->name, PATHINFO_EXTENSION));

        return match ($ending) {
            'docx' => $this->word($file),
            'xlsx' => $this->sheet($file),
            'csv' => $this->table($this->csv($file->contents())),
            default => '<pre>'.e(mb_substr(mb_convert_encoding($file->contents(), 'UTF-8', 'UTF-8, Windows-1252'), 0, 200_000)).'</pre>',
        };
    }

    private function word(MailFile $file): string
    {
        $page = $this->part($file, 'word/document.xml');
        $body = $page?->getElementsByTagName('body')->item(0);

        return $body ? $this->blocks($body) : $this->sorry();
    }

    private function blocks(\DOMNode $parent): string
    {
        $html = '';
        foreach ($parent->childNodes as $node) {
            if ($node->localName === 'p') {
                $style = $node instanceof \DOMElement ? $node->getElementsByTagName('pStyle')->item(0)?->getAttribute('w:val') : '';
                $isList = $node instanceof \DOMElement && $node->getElementsByTagName('numPr')->length > 0;
                $tag = preg_match('/^(Heading|Title)/i', (string) $style) ? 'h3' : 'p';
                $html .= "<{$tag}>".($isList ? '• ' : '').($this->runs($node) ?: '&nbsp;')."</{$tag}>";
            } elseif ($node->localName === 'tbl') {
                $html .= '<table>';
                foreach ($node->childNodes as $row) {
                    if ($row->localName === 'tr') {
                        $html .= '<tr>'.implode('', array_map(fn (\DOMNode $cell) => $cell->localName === 'tc' ? '<td>'.$this->blocks($cell).'</td>' : '', iterator_to_array($row->childNodes))).'</tr>';
                    }
                }
                $html .= '</table>';
            } elseif (in_array($node->localName, ['sdt', 'sdtContent'], true)) {
                $html .= $this->blocks($node);
            }
        }

        return $html;
    }

    private function runs(\DOMNode $paragraph): string
    {
        $html = '';
        foreach ($paragraph->childNodes as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }
            if ($node->localName !== 'r') {
                $html .= in_array($node->localName, ['hyperlink', 'ins', 'smartTag', 'sdt', 'sdtContent'], true) ? $this->runs($node) : '';

                continue;
            }
            $words = '';
            foreach ($node->childNodes as $piece) {
                $words .= match ($piece->localName) {
                    't' => e($piece->textContent), 'tab' => '&emsp;', 'br', 'cr' => '<br>', default => '',
                };
            }
            $look = $node->getElementsByTagName('rPr')->item(0);
            foreach (['b' => 'strong', 'i' => 'em', 'u' => 'u'] as $mark => $tag) {
                $set = $look?->getElementsByTagName($mark)->item(0);
                $words = $set && ! in_array($set->getAttribute('w:val'), ['0', 'false', 'none'], true) && $words !== '' ? "<{$tag}>{$words}</{$tag}>" : $words;
            }
            $html .= $words;
        }

        return $html;
    }

    private function sheet(MailFile $file): string
    {
        $shared = [];
        foreach ($this->part($file, 'xl/sharedStrings.xml')?->getElementsByTagName('si') ?? [] as $one) {
            $shared[] = $one->textContent;
        }
        $page = $this->part($file, 'xl/worksheets/sheet1.xml');
        if (! $page) {
            return $this->sorry();
        }
        $rows = [];
        foreach ($page->getElementsByTagName('row') as $row) {
            if (count($rows) >= self::ROWS) {
                break;
            }
            $cells = [];
            foreach ($row->getElementsByTagName('c') as $cell) {
                $at = $this->column($cell->getAttribute('r'), count($cells));
                if ($at >= self::COLUMNS) {
                    break;
                }
                $value = $cell->getElementsByTagName('v')->item(0)?->textContent ?? $cell->getElementsByTagName('is')->item(0)?->textContent ?? '';
                $cells[$at] = $cell->getAttribute('t') === 's' ? ($shared[(int) $value] ?? '') : $value;
            }
            $rows[] = $cells === [] ? [] : array_map(fn (int $at) => $cells[$at] ?? '', range(0, max(array_keys($cells))));
        }

        return $this->table($rows);
    }

    private function column(string $place, int $otherwise): int
    {
        if (! preg_match('/^([A-Z]{1,3})\d+$/', $place, $match)) {
            return $otherwise;
        }

        return array_reduce(str_split($match[1]), fn (int $sum, string $letter) => $sum * 26 + ord($letter) - 64, 0) - 1;
    }

    /** @return list<list<string|null>> */
    private function csv(string $contents): array
    {
        $contents = mb_convert_encoding(preg_replace('/^\xEF\xBB\xBF/', '', $contents), 'UTF-8', 'UTF-8, Windows-1252');
        $line = strtok($contents, "\n") ?: '';
        $by = substr_count($line, ';') > substr_count($line, ',') ? ';' : ',';
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $rows = [];
        while (count($rows) < self::ROWS && ($row = fgetcsv($stream, null, $by, '"', '')) !== false) {
            $rows[] = array_slice($row, 0, self::COLUMNS);
        }
        fclose($stream);

        return $rows;
    }

    /** @param  list<list<string|null>>  $rows */
    private function table(array $rows): string
    {
        return $rows === [] ? '<p>This file is empty.</p>' : '<table>'.implode('', array_map(fn (array $row) => '<tr>'.implode('', array_map(fn ($cell) => '<td>'.e((string) $cell).'</td>', $row)).'</tr>', $rows)).'</table>'
            .(count($rows) >= self::ROWS ? '<p>Only the first '.self::ROWS.' rows are shown. Download the file to see all.</p>' : '');
    }

    private function part(MailFile $file, string $name): ?\DOMDocument
    {
        $zip = new \ZipArchive;
        $at = tempnam(sys_get_temp_dir(), 'mail');
        try {
            file_put_contents($at, $file->contents());
            if ($zip->open($at, \ZipArchive::RDONLY) !== true) {
                return null;
            }
            $about = $zip->statName($name);
            // A small file can be packed so that it unpacks to gigabytes.
            $xml = $about && $about['size'] <= self::LARGEST_PART ? $zip->getFromName($name, self::LARGEST_PART) : false;
            $zip->close();
            $page = new \DOMDocument;

            return $xml && ! str_contains($xml, '<!DOCTYPE') && @$page->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT) ? $page : null;
        } finally {
            @unlink($at);
        }
    }

    private function sorry(): string
    {
        return '<p>This file cannot be shown here. Download it to open it.</p>';
    }
}
