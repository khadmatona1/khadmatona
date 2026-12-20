<?php

namespace App\Core\Notification\Notifications;

use Illuminate\Notifications\Notification;

/** A technical problem the admins should know about (failed backup, calendar sync error...). Bell only. */
class SystemAlert extends Notification
{
    public function __construct(
        private readonly string $title,
        private readonly string $detail = '',
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return ['type' => 'system_alert', 'title' => $this->title, 'detail' => mb_substr($this->detail, 0, 300)];
    }
}
