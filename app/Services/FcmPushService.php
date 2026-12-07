<?php

namespace App\Services;

use App\Models\FcmToken;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification as FirebaseNotification;
use Kreait\Firebase\Messaging\WebPushConfig;

class FcmPushService
{
    /**
     * Public Firebase Web App config safe for browser usage.
     */
    public static function publicWebConfig(): array
    {
        $web = config('firebase.web', []);

        return [
            'apiKey' => trim((string) ($web['api_key'] ?? '')),
            'authDomain' => trim((string) ($web['auth_domain'] ?? '')),
            'projectId' => trim((string) ($web['project_id'] ?? '')),
            'storageBucket' => trim((string) ($web['storage_bucket'] ?? '')),
            'messagingSenderId' => trim((string) ($web['messaging_sender_id'] ?? '')),
            'appId' => trim((string) ($web['app_id'] ?? '')),
            'vapidKey' => trim((string) ($web['vapid_key'] ?? '')),
        ];
    }

    /**
     * Return SHA-256 hashes of the given user's registered FCM tokens (never raw tokens).
     */
    public static function registeredTokenHashesForUser(?User $user): array
    {
        if (!$user) {
            return [];
        }

        return $user->fcmTokens()
            ->pluck('token')
            ->filter(fn($token) => is_string($token) && trim($token) !== '')
            ->map(fn($token) => hash('sha256', trim($token)))
            ->values()
            ->all();
    }

    /**
     * Whether minimum public Firebase Web SDK configuration exists.
     */
    public static function isWebConfigured(): bool
    {
        $cfg = self::publicWebConfig();

        return $cfg['apiKey'] !== ''
            && $cfg['projectId'] !== ''
            && $cfg['messagingSenderId'] !== ''
            && $cfg['appId'] !== ''
            && $cfg['vapidKey'] !== '';
    }

    /**
     * Whether server-side Firebase Admin credentials are available on disk or inline JSON.
     */
    public static function hasServerCredentials(): bool
    {
        $credentials = config('firebase.projects.app.credentials')
            ?: env('FIREBASE_CREDENTIALS')
            ?: env('GOOGLE_APPLICATION_CREDENTIALS');

        if (is_array($credentials)) {
            return !empty($credentials['project_id']) && !empty($credentials['private_key']);
        }

        if (!is_string($credentials) || trim($credentials) === '') {
            return false;
        }

        $trimmed = trim($credentials);
        if (str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            return is_array($decoded) && !empty($decoded['project_id']) && !empty($decoded['private_key']);
        }

        if (is_file($trimmed)) {
            return true;
        }

        return is_file(base_path($trimmed));
    }

    /**
     * Send an FCM push notification to all registered tokens for a recipient.
     * Never throws exceptions upstream and automatically removes invalid/expired tokens.
     */
    public function sendToUser(
        User $recipient,
        string $title,
        string $body,
        string $type,
        ?string $relatedType = null,
        ?int $relatedId = null,
        ?string $actionUrl = null
    ): bool {
        $tokens = FcmToken::where('user_id', $recipient->id)
            ->pluck('token')
            ->filter(fn($token) => is_string($token) && trim($token) !== '')
            ->values()
            ->all();

        if (empty($tokens)) {
            return false;
        }

        $messaging = $this->resolveMessaging();
        if (!$messaging) {
            Log::warning('[FcmPushService] Skipped push delivery — Firebase server credentials unavailable.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'credentials_configured' => self::hasServerCredentials(),
            ]);
            return false;
        }

        try {
            $targetLink = $actionUrl ?: '/';
            $message = CloudMessage::new()
                ->withNotification(FirebaseNotification::create($title, $body))
                ->withData([
                    'title' => $title,
                    'body' => $body,
                    'type' => $type,
                    'related_type' => (string) ($relatedType ?? ''),
                    'related_id' => (string) ($relatedId ?? ''),
                    'action_url' => $targetLink,
                ]);

            if ($httpsLink = self::resolveWebPushLink($actionUrl)) {
                $message = $message->withWebPushConfig(WebPushConfig::fromArray([
                    'fcm_options' => [
                        'link' => $httpsLink,
                    ],
                ]));
            }

            $report = $messaging->sendMulticast($message, $tokens);

            Log::info('[FcmPushService] FCM multicast completed.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'success_count' => $report->successes()->count(),
                'failure_count' => $report->failures()->count(),
            ]);

            if ($report->hasFailures()) {
                $failureReasons = [];
                foreach ($report->failures()->getItems() as $failure) {
                    $target = (string) ($failure->target()?->value() ?? '');
                    $failureReasons[] = [
                        'token_suffix' => $target !== '' ? '...' . substr($target, -8) : 'unknown',
                        'error' => $failure->error()?->getMessage() ?? 'Unknown FCM error',
                    ];
                }

                Log::warning('[FcmPushService] FCM multicast had delivery failures.', [
                    'user_id' => $recipient->id,
                    'type' => $type,
                    'success_count' => $report->successes()->count(),
                    'failure_count' => $report->failures()->count(),
                    'failures' => $failureReasons,
                ]);
            }

            $staleTokens = array_values(array_unique(array_merge(
                $report->unknownTokens(),
                $report->invalidTokens()
            )));

            if (!empty($staleTokens)) {
                FcmToken::where('user_id', $recipient->id)
                    ->whereIn('token', $staleTokens)
                    ->delete();
            }

            $successfulTokens = $report->validTokens();
            if (!empty($successfulTokens)) {
                FcmToken::where('user_id', $recipient->id)
                    ->whereIn('token', $successfulTokens)
                    ->update(['last_used_at' => now()]);
            }

            return $report->successes()->count() > 0;
        } catch (\Throwable $e) {
            Log::warning('[FcmPushService] Push delivery failed without interrupting application flow.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Resolve a valid HTTPS link for WebPush fcm_options.link (FCM HTTP v1 requires HTTPS).
     */
    protected static function resolveWebPushLink(?string $actionUrl): ?string
    {
        $candidate = trim((string) ($actionUrl ?? ''));
        if ($candidate === '') {
            $candidate = '/';
        }

        if (str_starts_with($candidate, '/')) {
            $candidate = url($candidate);
        }

        return str_starts_with(strtolower($candidate), 'https://') ? $candidate : null;
    }

    /**
     * Resolve Kreait Messaging instance (respects test mocks bound in container).
     */
    protected function resolveMessaging(): ?Messaging
    {
        if (app()->bound(Messaging::class)) {
            try {
                return app(Messaging::class);
            } catch (\Throwable) {
                return null;
            }
        }

        if (!self::hasServerCredentials()) {
            return null;
        }

        try {
            return app('firebase.messaging');
        } catch (\Throwable $e) {
            Log::warning('[FcmPushService] Unable to initialize Firebase Messaging.', [
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }
}
