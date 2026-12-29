<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A message somebody wrote, sent in the name of the institution. */
class PlainMessage extends Mailable
{
    /** @param  array<string, string>  $files  File name => contents. */
    public function __construct(public string $heading, public string $text, public string $institution, private array $files = []) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.message');
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        return array_map(fn (string $name) => Attachment::fromData(fn () => $this->files[$name], $name)->withMime(str_ends_with($name, '.pdf') ? 'application/pdf' : 'text/csv'), array_keys($this->files));
    }
}
