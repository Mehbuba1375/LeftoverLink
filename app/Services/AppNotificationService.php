<?php

namespace App\Services;

use App\Jobs\SendFcmPushNotificationJob;
use App\Models\FcmToken;
use App\Models\User;
use App\Notifications\LeftoverLinkNotification;
use Illuminate\Support\Facades\Log;

class AppNotificationService
{
    /**
     * Create a persistent database notification for the recipient and,
     * if the recipient has registered FCM device tokens, attempt FCM push delivery.
     * Failures in either channel are caught safely and never block callers.
     */
    public function dispatch(
        ?User $recipient,
        string $type,
        string $title,
        string $message,
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?string $actionUrl = null,
        array $meta = []
    ): void {
        if (!$recipient) {
            return;
        }

        try {
            $recipient->notify(new LeftoverLinkNotification(
                title: $title,
                message: $message,
                notificationType: $type,
                relatedType: $relatedType,
                relatedId: $relatedId,
                actionUrl: $actionUrl,
                meta: $meta
            ));
        } catch (\Throwable $e) {
            Log::warning('[AppNotificationService] Database notification failed.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
        }

        try {
            $tokenCount = FcmToken::where('user_id', $recipient->id)->count();
            if ($tokenCount === 0) {
                Log::info('[AppNotificationService] Skipped FCM push — recipient has no registered FCM tokens.', [
                    'user_id' => $recipient->id,
                    'type' => $type,
                ]);
                return;
            }

            Log::info('[AppNotificationService] Dispatching FCM push notification.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'token_count' => $tokenCount,
            ]);

            SendFcmPushNotificationJob::dispatchSync(
                userId: $recipient->id,
                title: $title,
                body: $message,
                type: $type,
                relatedType: $relatedType,
                relatedId: $relatedId,
                actionUrl: $actionUrl
            );
        } catch (\Throwable $e) {
            Log::warning('[AppNotificationService] FCM push dispatch failed.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
