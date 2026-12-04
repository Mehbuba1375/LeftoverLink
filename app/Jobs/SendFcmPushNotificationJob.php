<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\FcmPushService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendFcmPushNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 15;

    public function __construct(
        public readonly int $userId,
        public readonly string $title,
        public readonly string $body,
        public readonly string $type,
        public readonly ?string $relatedType = null,
        public readonly ?int $relatedId = null,
        public readonly ?string $actionUrl = null,
    ) {}

    public function handle(FcmPushService $fcmPushService): void
    {
        try {
            $recipient = User::find($this->userId);
            if (!$recipient) {
                return;
            }

            $fcmPushService->sendToUser(
                $recipient,
                $this->title,
                $this->body,
                $this->type,
                $this->relatedType,
                $this->relatedId,
                $this->actionUrl
            );
        } catch (\Throwable $e) {
            Log::warning('[SendFcmPushNotificationJob] FCM dispatch error caught safely.', [
                'user_id' => $this->userId,
                'type' => $this->type,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
