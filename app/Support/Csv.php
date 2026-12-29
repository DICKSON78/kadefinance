<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

class Csv
{
    /** @param  iterable<array<int, mixed>>  $rows */
    public static function download(string $name, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            self::write($out, $rows);
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param  iterable<array<int, mixed>>  $rows */
    public static function text(iterable $rows): string
    {
        $out = fopen('php://temp', 'w+');
        self::write($out, $rows);
        rewind($out);
        $text = (string) stream_get_contents($out);
        fclose($out);

        return $text;
    }

    /**
     * Rows of a file somebody uploaded, by their line in it. Commas and semicolons both work.
     *
     * @param  array<string, bool>  $columns  Column name => whether the file must have it.
     * @return array<int, array<string, ?string>>
     *
     * @throws \DomainException when the file is not as asked
     */
    public static function read(string $path, array $columns, int $most): array
    {
        $file = fopen($path, 'r');
        $first = (string) fgets($file);
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';
        $header = array_map(fn ($name) => str_replace(' ', '_', strtolower(trim((string) $name))), str_getcsv(preg_replace('/^\xEF\xBB\xBF/', '', $first), $separator, escape: ''));

        $missing = array_diff(array_keys(array_filter($columns)), $header);
        if ($missing) {
            throw new \DomainException('The first line of the file must name the columns. Missing: '.implode(', ', $missing).'.');
        }

        $rows = [];
        for ($line = 2; ($cells = fgetcsv($file, separator: $separator, escape: '')) !== false; $line++) {
            $cells = array_map(fn ($cell) => trim((string) $cell), $cells);
            if (implode('', $cells) === '') {
                continue;
            }
            foreach (array_keys($columns) as $name) {
                $place = array_search($name, $header, true);
                $value = $place === false ? '' : ($cells[$place] ?? '');
                $rows[$line][$name] = $value === '' ? null : (mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'Windows-1252'));
            }
            if (count($rows) > $most) {
                throw new \DomainException('A file may hold '.number_format($most).' rows. Split it into parts.');
            }
        }
        fclose($file);

        if ($rows === []) {
            throw new \DomainException('The file has no rows under its first line.');
        }

        return $rows;
    }

    /**
     * @param  resource  $out
     * @param  iterable<array<int, mixed>>  $rows
     */
    private static function write($out, iterable $rows): void
    {
        // Excel reads the file as UTF-8 only with this mark in front.
        fwrite($out, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($out, array_map(self::plain(...), $row), escape: '');
        }
    }

    /** Text a spreadsheet would run as a formula is kept as text. */
    private static function plain(mixed $value): mixed
    {
        return is_string($value) && ! is_numeric($value) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
    }
}
