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
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'icon' => $this->icon];
    }
}
