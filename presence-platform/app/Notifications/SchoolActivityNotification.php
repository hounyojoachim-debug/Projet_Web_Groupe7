<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class SchoolActivityNotification extends Notification
{
    public function __construct(
        private readonly string $category,
        private readonly string $title,
        private readonly string $message,
        private readonly array $context = [],
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return array_merge($this->context, [
            'category' => $this->category,
            'title' => $this->title,
            'message' => $this->message,
        ]);
    }
}
