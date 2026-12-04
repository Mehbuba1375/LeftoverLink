<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LeftoverLinkNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $title,
        public readonly string $message,
        public readonly string $notificationType,
        public readonly ?string $relatedType = null,
        public readonly ?int $relatedId = null,
        public readonly ?string $actionUrl = null,
        public readonly array $meta = [],
    ) {}

    /**
     * Persist to Laravel's database notifications table.
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * Structured payload stored in notifications.data.
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'type' => $this->notificationType,
            'related_type' => $this->relatedType,
            'related_id' => $this->relatedId,
            'action_url' => $this->actionUrl,
            'meta' => $this->meta,
        ];
    }
}
