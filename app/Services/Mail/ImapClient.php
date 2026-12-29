<?php

namespace App\Services\Mail;

/** Talks to a mail server that keeps the mail (IMAP, RFC 3501), just enough to read an inbox. The connection is always encrypted. */
class ImapClient
{
    private const SECONDS = 20;

    /** @var resource|null */
    private $stream = null;

    private int $turn = 0;

    public function open(string $host, int $port, string $user, string $password, bool $isTlsFromTheStart = true): void
    {
        $context = stream_context_create(['ssl' => ['peer_name' => $host, 'SNI_enabled' => true] + (array) config('mail.imap_ssl', [])]);
        error_clear_last();
        $stream = @stream_socket_client(($isTlsFromTheStart ? 'ssl' : 'tcp')."://{$host}:{$port}", $code, $why, self::SECONDS, STREAM_CLIENT_CONNECT, $context);
        if (! $stream) {
            $isUntrusted = str_contains((string) (error_get_last()['message'] ?? ''), 'certificate');
            throw new \RuntimeException($isUntrusted ? "The certificate of the mail server {$host} is not trusted, so nothing was sent to it." : "The mail server {$host} did not answer on port {$port}.".($why ? " {$why}." : ''));
        }
        stream_set_timeout($stream, self::SECONDS);
        $this->stream = $stream;
        $hello = $this->line();
        if (! str_starts_with($hello['text'], '* OK') && ! str_starts_with($hello['text'], '* PREAUTH')) {
            throw new \RuntimeException('The mail server refused the connection.');
        }
        if (! $isTlsFromTheStart) {
            $this->ask('STARTTLS', 'The mail server does not offer an encrypted connection on this port.');
            if (@stream_socket_enable_crypto($stream, true, STREAM_CRYPTO_METHOD_TLS_CLIENT) !== true) {
                throw new \RuntimeException('The encrypted connection to the mail server could not be made.');
            }
        }
        $this->ask('LOGIN '.$this->quoted($user).' '.$this->quoted($password), 'The mail server did not accept the username and password.');
    }

    /** @return array{validity: int, count: int} */
    public function inbox(): array
    {
        $found = ['validity' => 0, 'count' => 0];
        foreach ($this->ask('SELECT INBOX', 'The inbox could not be opened.') as $line) {
            if (preg_match('/UIDVALIDITY (\d+)/', $line['text'], $match)) {
                $found['validity'] = (int) $match[1];
            } elseif (preg_match('/^\* (\d+) EXISTS/', $line['text'], $match)) {
                $found['count'] = (int) $match[1];
            }
        }

        return $found;
    }

    /** @return list<int> Numbers of the messages after this one, the oldest first. */
    public function after(int $uid): array
    {
        return array_values(array_filter($this->search('UID '.($uid + 1).':*'), fn (int $one) => $one > $uid));
    }

    /** @return list<int> */
    public function since(\DateTimeInterface $day): array
    {
        return $this->search('SINCE '.$day->format('d-M-Y'));
    }

    /** @return array{raw: string, isSeen: bool, size: int} Raw is empty when the message is larger than allowed. */
    public function message(int $uid, int $largest): array
    {
        $about = implode(' ', array_column($this->ask("UID FETCH {$uid} (FLAGS RFC822.SIZE)", 'A message could not be read.'), 'text'));
        $size = preg_match('/RFC822\.SIZE (\d+)/i', $about, $match) ? (int) $match[1] : 0;
        $raw = '';
        // Of a message that is too large the first lines are enough to say who wrote and about what.
        foreach ($this->ask("UID FETCH {$uid} ".($size > $largest ? 'BODY.PEEK[HEADER]' : 'BODY.PEEK[]'), 'A message could not be read.') as $line) {
            $raw = $line['parts'][0] ?? $raw;
        }

        return ['raw' => $raw, 'isSeen' => stripos($about, '\Seen') !== false, 'size' => $size];
    }

    /** @param  list<int>  $uids */
    public function markSeen(array $uids): void
    {
        foreach (array_chunk($uids, 100) as $some) {
            $this->ask('UID STORE '.implode(',', $some).' +FLAGS.SILENT (\Seen)', 'The messages could not be marked as read.');
        }
    }

    public function close(): void
    {
        if ($this->stream) {
            @fwrite($this->stream, "Z LOGOUT\r\n");
            @fclose($this->stream);
            $this->stream = null;
        }
    }

    /** @return list<int> */
    private function search(string $what): array
    {
        $uids = [];
        foreach ($this->ask("UID SEARCH {$what}", 'The inbox could not be searched.') as $line) {
            if (preg_match('/^\* SEARCH ([\d ]+)/', $line['text'], $match)) {
                $uids = [...$uids, ...array_map('intval', preg_split('/ +/', trim($match[1])))];
            }
        }
        sort($uids);

        return $uids;
    }

    /**
     * @param  string|list<string>  $command
     * @return list<array{text: string, parts: list<string>}>
     */
    private function ask(string $command, string $problem): array
    {
        $tag = 'A'.(++$this->turn);
        // A long or foreign word goes by itself, after the server says it waits for it.
        $pieces = preg_split('/(\{\d+\}\r\n)/', "{$tag} {$command}\r\n", -1, PREG_SPLIT_DELIM_CAPTURE);
        for ($i = 0; $i < count($pieces); $i += 2) {
            $this->write($pieces[$i].($pieces[$i + 1] ?? ''));
            if (isset($pieces[$i + 1]) && ! str_starts_with($this->line()['text'], '+')) {
                throw new \RuntimeException($problem);
            }
        }
        $answer = [];
        while (true) {
            $line = $this->line();
            if (str_starts_with($line['text'], $tag.' ')) {
                if (! str_starts_with($line['text'], $tag.' OK')) {
                    throw new \RuntimeException($problem);
                }

                return $answer;
            }
            $answer[] = $line;
        }
    }

    /** One answer of the server; the long parts it announces with their length are kept apart. @return array{text: string, parts: list<string>} */
    private function line(): array
    {
        $text = '';
        $parts = [];
        while (true) {
            $line = fgets($this->stream);
            if ($line === false) {
                throw new \RuntimeException('The mail server stopped answering.');
            }
            $text .= $line;
            if (! preg_match('/\{(\d+)\}\r?\n$/', $line, $match)) {
                return ['text' => rtrim($text, "\r\n"), 'parts' => $parts];
            }
            $parts[] = $this->read((int) $match[1]);
        }
    }

    private function read(int $length): string
    {
        $found = '';
        while (strlen($found) < $length) {
            $more = fread($this->stream, min(65536, $length - strlen($found)));
            if ($more === false || $more === '') {
                throw new \RuntimeException('The mail server stopped in the middle of a message.');
            }
            $found .= $more;
        }

        return $found;
    }

    private function write(string $text): void
    {
        for ($done = 0; $done < strlen($text); $done += $now) {
            $now = @fwrite($this->stream, substr($text, $done));
            if (! $now) {
                throw new \RuntimeException('The mail server closed the connection.');
            }
        }
    }

    private function quoted(string $word): string
    {
        return preg_match('/^[\x20-\x7E]*$/', $word) ? '"'.addcslashes($word, '"\\').'"' : '{'.strlen($word)."}\r\n{$word}";
    }
}
