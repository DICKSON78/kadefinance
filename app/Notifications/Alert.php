<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/** One line behind the bell in the header: what happened, and where to look. */
class Alert extends Notification
{
    /** @param  string  $url  A path inside the application. */
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly string $url,
        public readonly string $icon = 'ph-bell',
        /** It asks for a job that also stands under "Waiting for you", so it is over when the job is. */
        public readonly bool $isJob = false,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string|bool> */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'icon' => $this->icon, ...($this->isJob ? ['job' => true] : [])];
    }
}
