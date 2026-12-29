<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Symfony\Component\Mime\Email;

/** A message somebody wrote, sent in the name of the institution. */
class PlainMessage extends Mailable
{
    /**
     * @param  array<string, string>  $files  File name => contents.
     * @param  array<string, array{contents: string, mime: string}>  $pictures  Shown inside the text where it says cid:name.
     * @param  ?string  $dressed  The text with bold words, lists and pictures; already cleaned.
     */
    public function __construct(public string $heading, public string $text, public string $institution, private array $files = [], public ?string $dressed = null, private array $pictures = [], private ?string $number = null, private ?string $answers = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading, using: [function (Email $mail): void {
            foreach ($this->pictures as $name => $picture) {
                $mail->embed($picture['contents'], $name, $picture['mime']);
            }
        }]);
    }

    public function content(): Content
    {
        return $this->dressed === null ? new Content(view: 'emails.message') : new Content(view: 'emails.written', text: 'emails.written_text');
    }

    public function headers(): Headers
    {
        return new Headers(messageId: $this->number, references: $this->answers ? [$this->answers] : [], text: $this->answers ? ['In-Reply-To' => "<{$this->answers}>"] : []);
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn (string $name) => Attachment::fromData(fn () => $this->files[$name], $name)->withMime($this->kind($name)), array_map('strval', array_keys($this->files)));
    }

    private function kind(string $name): string
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf', 'csv' => 'text/csv', 'ics' => 'text/calendar',
            default => (new \finfo(FILEINFO_MIME_TYPE))->buffer($this->files[$name]) ?: 'application/octet-stream',
        };
    }
}
