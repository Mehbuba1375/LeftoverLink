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
     * Inspect server-side Firebase Admin credentials safely without exposing secrets.
     */
    public static function serverCredentialDiagnostics(): array
    {
        $credentials = config('firebase.projects.app.credentials')
            ?: env('FIREBASE_CREDENTIALS')
            ?: env('GOOGLE_APPLICATION_CREDENTIALS');

        $webProjectId = trim((string) config('firebase.web.project_id', ''));

        if (is_array($credentials)) {
            $valid = !empty($credentials['project_id']) && !empty($credentials['private_key']);
            $credProjectId = trim((string) ($credentials['project_id'] ?? ''));

            return [
                'valid' => $valid,
                'reason' => $valid ? 'ok' : 'invalid_array_credentials',
                'source' => 'array',
                'project_id_matches_web' => $webProjectId === '' || ($credProjectId !== '' && $credProjectId === $webProjectId),
            ];
        }

        if (!is_string($credentials) || trim($credentials) === '') {
            return [
                'valid' => false,
                'reason' => 'missing_credentials',
                'source' => 'none',
                'project_id_matches_web' => false,
            ];
        }

        $trimmed = trim(trim($credentials), "\"'");
        if (str_starts_with($trimmed, '{')) {
            $decoded = json_decode($trimmed, true);
            $valid = is_array($decoded) && !empty($decoded['project_id']) && !empty($decoded['private_key']);
            $credProjectId = is_array($decoded) ? trim((string) ($decoded['project_id'] ?? '')) : '';

            return [
                'valid' => $valid,
                'reason' => $valid ? 'ok' : 'invalid_inline_json',
                'source' => 'inline_json',
                'project_id_matches_web' => $webProjectId === '' || ($credProjectId !== '' && $credProjectId === $webProjectId),
            ];
        }

        $resolvedPath = self::resolveCredentialFilePath($trimmed);
        if ($resolvedPath === null) {
            return [
                'valid' => false,
                'reason' => 'file_not_found',
                'source' => 'file',
                'file_basename' => basename($trimmed),
                'project_id_matches_web' => false,
            ];
        }

        if (!is_readable($resolvedPath)) {
            return [
                'valid' => false,
                'reason' => 'file_unreadable',
                'source' => 'file',
                'file_basename' => basename($resolvedPath),
                'project_id_matches_web' => false,
            ];
        }

        $raw = @file_get_contents($resolvedPath);
        if (!is_string($raw) || $raw === '') {
            return [
                'valid' => false,
                'reason' => 'file_unreadable',
                'source' => 'file',
                'file_basename' => basename($resolvedPath),
                'project_id_matches_web' => false,
            ];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded) || empty($decoded['project_id']) || empty($decoded['private_key']) || empty($decoded['client_email'])) {
            return [
                'valid' => false,
                'reason' => 'invalid_service_account_json',
                'source' => 'file',
                'file_basename' => basename($resolvedPath),
                'project_id_matches_web' => false,
            ];
        }

        $credProjectId = trim((string) $decoded['project_id']);

        return [
            'valid' => true,
            'reason' => 'ok',
            'source' => 'file',
            'file_basename' => basename($resolvedPath),
            'project_id_matches_web' => $webProjectId === '' || $credProjectId === $webProjectId,
        ];
    }

    /**
     * Resolve credential file path safely across local paths, runtime private copies, and Render /etc/secrets mounts.
     */
    protected static function resolveCredentialFilePath(string $path): ?string
    {
        if ($path === '') {
            return null;
        }

        $basename = basename($path);
        $candidates = array_values(array_unique(array_filter([
            $path,
            base_path($path),
            storage_path('app/private/' . $basename),
            '/etc/secrets/' . $basename,
        ])));

        foreach ($candidates as $candidate) {
            if (is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Whether server-side Firebase Admin credentials are available on disk or inline JSON.
     */
    public static function hasServerCredentials(): bool
    {
        return self::serverCredentialDiagnostics()['valid'];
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

            Log::info('[FcmPushService] Dispatching FCM multicast.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'token_count' => count($tokens),
                'has_https_webpush_link' => $httpsLink !== null,
            ]);

            $report = $messaging->sendMulticast($message, $tokens);

            $staleTokens = array_values(array_unique(array_merge(
                $report->unknownTokens(),
                $report->invalidTokens()
            )));

            Log::info('[FcmPushService] FCM multicast completed.', [
                'user_id' => $recipient->id,
                'type' => $type,
                'success_count' => $report->successes()->count(),
                'failure_count' => $report->failures()->count(),
                'stale_removed_count' => count($staleTokens),
            ]);

            if ($report->hasFailures()) {
                $failureReasons = [];
                foreach ($report->failures()->getItems() as $failure) {
                    $target = (string) ($failure->target()?->value() ?? '');
                    $error = $failure->error();
                    $failureReasons[] = [
                        'token_suffix' => $target !== '' ? '...' . substr($target, -8) : 'unknown',
                        'error_class' => $error ? class_basename($error) : 'Unknown',
                        'error' => $error?->getMessage() ?? 'Unknown FCM error',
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

        $diag = self::serverCredentialDiagnostics();
        if (!$diag['valid']) {
            Log::warning('[FcmPushService] Firebase Admin credentials check failed.', [
                'reason' => $diag['reason'],
                'source' => $diag['source'],
                'file_basename' => $diag['file_basename'] ?? null,
            ]);
            return null;
        }

        if (!$diag['project_id_matches_web']) {
            Log::warning('[FcmPushService] Firebase service-account project_id does not match FIREBASE_WEB_PROJECT_ID.', [
                'source' => $diag['source'],
            ]);
        }

        $configuredCreds = config('firebase.projects.app.credentials')
            ?: env('FIREBASE_CREDENTIALS')
            ?: env('GOOGLE_APPLICATION_CREDENTIALS');
        if (is_string($configuredCreds) && !str_starts_with(trim($configuredCreds), '{')) {
            $cleanedCreds = trim(trim($configuredCreds), "\"'");
            $resolvedFile = self::resolveCredentialFilePath($cleanedCreds);
            if ($resolvedFile !== null && $resolvedFile !== $configuredCreds) {
                config(['firebase.projects.app.credentials' => $resolvedFile]);
                app()->forgetInstance('firebase.manager');
                app()->forgetInstance('firebase.messaging');
            }
        }

        try {
            $messaging = app('firebase.messaging');
            Log::info('[FcmPushService] Firebase Admin Messaging initialized.', [
                'source' => $diag['source'],
                'project_id_matches_web' => $diag['project_id_matches_web'],
            ]);
            return $messaging;
        } catch (\Throwable $e) {
            Log::warning('[FcmPushService] Unable to initialize Firebase Messaging.', [
                'error_class' => class_basename($e),
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }
}
