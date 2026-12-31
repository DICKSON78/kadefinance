<?php

namespace App\Support;

use Carbon\CarbonImmutable;

/** Reads the statement files that banks and mobile money networks give: their column names differ, their meaning does not. */
class StatementFile
{
    private const MOST = 5000;

    /** What each column can be called, in small letters without signs. */
    private const NAMES = [
        'date' => ['date', 'transactiondate', 'trandate', 'transdate', 'txndate', 'valuedate', 'postingdate', 'postdate', 'completiontime', 'initiationtime', 'tarehe'],
        'description' => ['description', 'details', 'narration', 'narrative', 'particulars', 'transactiondetails', 'transactiontype', 'reasontype', 'remarks', 'maelezo'],
        'reference' => ['reference', 'ref', 'refno', 'referenceno', 'referencenumber', 'transactionid', 'transactionreference', 'receiptno', 'receipt', 'chequeno', 'txnid', 'kumbukumbu'],
        'in' => ['credit', 'creditamount', 'credits', 'cr', 'paidin', 'moneyin', 'deposit', 'deposits', 'in', 'credittzs', 'kuingia'],
        'out' => ['debit', 'debitamount', 'debits', 'dr', 'withdrawn', 'withdrawal', 'withdrawals', 'moneyout', 'paidout', 'out', 'debittzs', 'kutoka'],
        'amount' => ['amount', 'transactionamount', 'amounttzs', 'kiasi'],
        'balance' => ['balance', 'runningbalance', 'closingbalance', 'bookbalance', 'balancetzs', 'salio'],
    ];

    /**
     * @return list<array{date: string, description: ?string, reference: ?string, amount: float, balance: ?float}> Money in above zero, money out below.
     *
     * @throws \DomainException when the file cannot be understood
     */
    public static function read(string $path): array
    {
        $file = fopen($path, 'r');
        $sample = (string) fread($file, 8192);
        rewind($file);
        if (str_starts_with($sample, "PK\x03\x04") || str_starts_with($sample, '%PDF') || str_starts_with($sample, "\xD0\xCF")) {
            throw new \DomainException('This is an Excel or PDF file. Open it, save it as CSV, and choose that file.');
        }
        $separator = collect([',', ';', "\t", '|'])->sortByDesc(fn (string $sign) => substr_count($sample, $sign))->first();

        $columns = null;
        $rows = $faults = [];
        for ($line = 1; ($cells = fgetcsv($file, separator: $separator, escape: '')) !== false; $line++) {
            $cells = array_map(fn ($cell) => trim(preg_replace('/^\xEF\xBB\xBF/', '', mb_check_encoding((string) $cell, 'UTF-8') ? (string) $cell : mb_convert_encoding((string) $cell, 'UTF-8', 'Windows-1252'))), $cells);
            if ($columns === null) {
                // Banks write their name and the account above the table.
                $columns = self::columns($cells);
                if ($columns === null && $line > 40) {
                    break;
                }

                continue;
            }
            $of = fn (string $name): string => isset($columns[$name]) ? ($cells[$columns[$name]] ?? '') : '';
            $date = self::date($of('date'));
            $amount = isset($columns['amount']) && ! isset($columns['in']) ? self::number($of('amount')) : (float) abs(self::number($of('in')) ?? 0) - abs(self::number($of('out')) ?? 0);
            if ($date === null || ! $amount) {
                // Totals, opening balances and empty lines have no date or no amount; anything else is a fault.
                if ($date === null && $amount && $of('date') !== '') {
                    $faults[] = $line;
                }

                continue;
            }
            $rows[] = ['date' => $date, 'description' => mb_substr($of('description'), 0, 500) ?: null, 'reference' => mb_substr($of('reference'), 0, 100) ?: null, 'amount' => round($amount, 2), 'balance' => self::number($of('balance'))];
            if (count($rows) > self::MOST) {
                throw new \DomainException('A statement may hold '.number_format(self::MOST).' lines. Split it into parts.');
            }
        }
        fclose($file);

        if ($columns === null) {
            throw new \DomainException('The columns were not found. The file needs a line that names the date, and the money in and out (or the amount).');
        }
        if ($faults) {
            throw new \DomainException('The date could not be read on line '.implode(', ', array_slice($faults, 0, 5)).'. Write dates as 31/12/2026 or 2026-12-31.');
        }
        if ($rows === []) {
            throw new \DomainException('The file has no movements.');
        }

        return $rows;
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, int>|null
     */
    private static function columns(array $cells): ?array
    {
        $found = [];
        foreach ($cells as $place => $cell) {
            $plain = preg_replace('/[^a-z]/', '', strtolower($cell));
            foreach (self::NAMES as $name => $known) {
                if (! isset($found[$name]) && in_array($plain, $known, true)) {
                    $found[$name] = $place;
                    break;
                }
            }
        }

        return isset($found['date']) && (isset($found['amount']) || (isset($found['in']) && isset($found['out']))) ? $found : null;
    }

    /** Days come before months, as they are written in Tanzania. */
    private static function date(string $text): ?string
    {
        $day = trim(preg_split('/[T ]\d{1,2}:/', $text)[0]);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'd M Y', 'd-M-Y', 'd F Y', 'd/m/y', 'd-M-y', 'Y/m/d', 'Ymd'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $day);
            if ($date && ($problems = \DateTimeImmutable::getLastErrors()) === false) {
                return CarbonImmutable::instance($date)->toDateString();
            }
        }

        return null;
    }

    /** 1,250,000.00, (500), 500 DR and TZS 500 are all amounts. */
    private static function number(string $text): ?float
    {
        $below = preg_match('/^\s*-|^\s*\(.*\)\s*$|\bDR\b/i', $text) === 1;
        $plain = preg_replace('/[^0-9.]/', '', str_replace(',', '', $text));

        return is_numeric($plain) ? ($below ? -1 : 1) * (float) $plain : null;
    }
}
