<?php

namespace App\Services\Mail;

use Illuminate\Support\Carbon;

/** Takes an email apart as it came from the server (RFC 5322 and MIME): who, when, the words and the files. */
class MimeReader
{
    private const DEEPEST = 12;

    /**
     * @return array{from: array{name: string, email: string}, to: list<string>, cc: list<string>, reply_to: ?string, subject: string, date: ?Carbon, message_id: ?string, refers: list<string>, text: string, html: string, files: list<array{name: string, contents: string, cid: ?string}>}
     */
    public function read(string $raw): array
    {
        [$head, $body] = $this->split($raw);
        $found = ['text' => '', 'html' => '', 'files' => []];
        $this->part($head, $body, $found, 0);
        $from = $this->addresses($head['from'] ?? '')[0] ?? ['name' => '', 'email' => ''];
        preg_match_all('/<([^<>\s]+)>/', ($head['references'] ?? '').' '.($head['in-reply-to'] ?? ''), $refers);

        return $found + [
            'from' => $from, 'to' => array_column($this->addresses($head['to'] ?? ''), 'email'), 'cc' => array_column($this->addresses($head['cc'] ?? ''), 'email'),
            'reply_to' => $this->addresses($head['reply-to'] ?? '')[0]['email'] ?? null, 'subject' => $this->words($head['subject'] ?? ''),
            'date' => rescue(fn () => filled($head['date'] ?? null) ? Carbon::parse(preg_replace('/\s*\([^)]*\)\s*$/', '', $head['date']))->setTimezone(config('app.timezone')) : null, null, false),
            'message_id' => preg_match('/<([^<>\s]+)>/', $head['message-id'] ?? '', $match) ? $match[1] : null, 'refers' => array_values(array_unique($refers[1])),
        ];
    }

    /** @return array{array<string, string>, string} */
    private function split(string $raw): array
    {
        $parts = preg_split('/\r?\n\r?\n/', ltrim($raw, "\r\n"), 2);
        // A part without any heads begins with an empty line.
        if (preg_match('/^\r?\n/', $raw)) {
            $parts = ['', ltrim($raw, "\r\n")];
        }
        $head = [];
        foreach (preg_split('/\r?\n(?![ \t])/', $parts[0]) as $line) {
            [$name, $value] = explode(':', $line, 2) + [1 => ''];
            $name = strtolower(trim($name));
            $value = trim((string) preg_replace('/\r?\n[ \t]+/', ' ', $value));
            if ($name !== '' && ! isset($head[$name])) {
                $head[$name] = $value;
            }
        }

        return [$head, $parts[1] ?? ''];
    }

    /**
     * @param  array<string, string>  $head
     * @param  array{text: string, html: string, files: list<array{name: string, contents: string, cid: ?string}>}  $found
     */
    private function part(array $head, string $body, array &$found, int $depth): void
    {
        [$type, $of] = $this->value($head['content-type'] ?? 'text/plain');
        [$place, $placed] = $this->value($head['content-disposition'] ?? '');
        if (str_starts_with($type, 'multipart/') && filled($of['boundary'] ?? null) && $depth < self::DEEPEST) {
            $pieces = preg_split('/(?:^|\r?\n)--'.preg_quote($of['boundary'], '/').'(--)?[ \t]*(?:\r?\n|$)/', $body);
            foreach (array_slice($pieces, 1) as $piece) {
                if (trim($piece) !== '') {
                    [$inner, $words] = $this->split($piece);
                    $this->part($inner, $words, $found, $depth + 1);
                }
            }

            return;
        }

        $contents = match (strtolower(trim($head['content-transfer-encoding'] ?? ''))) {
            'base64' => (string) base64_decode((string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        $name = $this->words($placed['filename'] ?? $of['name'] ?? '');
        $isWords = in_array($type, ['text/plain', 'text/html'], true) && $place !== 'attachment' && $name === '';
        if ($isWords) {
            $words = $this->utf8($contents, $of['charset'] ?? 'utf-8');
            $key = $type === 'text/html' ? 'html' : 'text';
            $found[$key] .= ($found[$key] === '' ? '' : "\n").$words;
        } elseif (str_starts_with($type, 'message/') || $name !== '' || $place !== '' || filled($head['content-id'] ?? null)) {
            $cid = trim($head['content-id'] ?? '', " \t<>");
            $ending = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'message/rfc822' => 'eml', 'application/pdf' => 'pdf', 'text/calendar' => 'ics'][$type] ?? 'bin';
            $found['files'][] = ['name' => $name !== '' ? $name : 'file-'.(count($found['files']) + 1).'.'.$ending, 'contents' => $contents, 'cid' => $cid !== '' ? $cid : null];
        }
    }

    /**
     * A value with its parameters, also when a long or foreign one was cut in pieces (RFC 2231).
     *
     * @return array{string, array<string, string>}
     */
    private function value(string $line): array
    {
        $main = strtolower(trim(strtok($line, ';') ?: ''));
        preg_match_all('/;\s*([\w-]+)(?:\*(\d+))?(\*)?\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;\s]*))/', $line, $all, PREG_SET_ORDER);
        $values = [];
        $sets = [];
        foreach ($all as $one) {
            $name = strtolower($one[1]);
            $value = ($one[5] ?? '') !== '' ? $one[5] : stripslashes($one[4] ?? '');
            if ($one[3] === '*') {
                if ((int) $one[2] === 0 && preg_match("/^([^']*)'[^']*'(.*)$/s", $value, $match)) {
                    $sets[$name] = $match[1];
                    $value = $match[2];
                }
                $value = rawurldecode($value);
            }
            $values[$name] = ($one[2] !== '' && (int) $one[2] > 0 ? $values[$name] ?? '' : '').$value;
        }
        foreach ($sets as $name => $set) {
            $values[$name] = $this->utf8($values[$name], $set);
        }

        return [$main, $values];
    }

    /** @return list<array{name: string, email: string}> */
    private function addresses(string $line): array
    {
        $found = [];
        // Commas inside quotes belong to a name.
        foreach (preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $line) as $one) {
            $email = preg_match('/<([^<>]+)>/', $one, $match) ? $match[1] : $one;
            $email = mb_strtolower(trim((string) preg_replace('/\([^)]*\)/', '', $email)));
            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $name = str_contains($one, '<') ? trim($this->words(trim(strstr($one, '<', true)))) : '';
                $found[] = ['name' => trim(stripslashes($name), " \t\"'"), 'email' => $email];
            }
        }

        return $found;
    }

    /** Heads are ASCII; other letters are written as =?utf-8?B?...?=. */
    private function words(string $text): string
    {
        $text = (string) preg_replace('/(\?=)\s+(=\?)/', '$1$2', $text);
        $text = (string) preg_replace_callback('/=\?([\w-]+)(?:\*[\w-]+)?\?([BQ])\?([^?]*)\?=/i', fn (array $one): string => $this->utf8(strtoupper($one[2]) === 'B' ? (string) base64_decode($one[3]) : quoted_printable_decode(str_replace('_', ' ', $one[3])), $one[1]), $text);

        return trim($this->utf8($text, 'utf-8'));
    }

    private function utf8(string $text, string $set): string
    {
        $set = strtolower(trim($set, " \"'"));
        if (! in_array($set, ['', 'utf-8', 'utf8', 'us-ascii', 'ascii'], true)) {
            $text = rescue(fn () => mb_convert_encoding($text, 'UTF-8', $set), fn () => (string) @iconv($set, 'UTF-8//IGNORE', $text), false) ?: $text;
        }
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }

        return str_replace("\0", '', $text);
    }
}
