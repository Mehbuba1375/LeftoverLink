<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class ActivityLogger
{
    /**
     * Keys that must never be persisted inside activity log properties.
     */
    private const SENSITIVE_KEYS = [
        'password',
        'remember_token',
        'token',
        'fcm_token',
        'tran_id',
        'val_id',
        'store_passwd',
        'api_key',
        'secret',
        'email',
        'phone',
    ];

    /**
     * Record a domain activity entry using Spatie Laravel Activitylog without
     * ever failing or rolling back the originating business transaction.
     */
    public static function log(
        ?User $actor,
        string $logName,
        string $event,
        string $description,
        ?Model $subject = null,
        array $old = [],
        array $attributes = [],
        array $context = [],
        ?string $subjectTitle = null,
        ?string $subjectTypeLabel = null
    ): void {
        if (!config('activitylog.enabled', true)) {
            return;
        }

        try {
            $sanitizedOld = self::sanitize($old);
            $sanitizedAttributes = self::sanitize($attributes);
            $sanitizedContext = self::sanitize($context);

            $properties = array_filter([
                'causer_name' => $actor?->name,
                'causer_role' => $actor?->role,
                'subject_type_label' => $subjectTypeLabel ?? ($subject ? class_basename($subject) : null),
                'subject_id' => $subject?->getKey(),
                'subject_title' => $subjectTitle,
                'old' => !empty($sanitizedOld) ? $sanitizedOld : null,
                'attributes' => !empty($sanitizedAttributes) ? $sanitizedAttributes : null,
                'context' => !empty($sanitizedContext) ? $sanitizedContext : null,
            ], static fn($value) => $value !== null && $value !== []);

            $logger = activity($logName)->event($event);

            if ($actor) {
                $logger->causedBy($actor);
            }

            if ($subject && $subject->exists) {
                $logger->performedOn($subject);
            } elseif ($subject) {
                // Subject already deleted (e.g. deleted food listing): still preserve type & ID in properties.
                $logger->tap(function ($activity) use ($subject) {
                    $activity->subject_type = $subject->getMorphClass();
                    $activity->subject_id = $subject->getKey();
                });
            }

            $logger->withProperties($properties)->log($description);
        } catch (\Throwable $e) {
            Log::warning('[ActivityLogger] Failed to write activity log.', [
                'event' => $event,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Recursively strip sensitive fields from property payloads.
     */
    private static function sanitize(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $clean[$key] = self::sanitize($value);
            } elseif ($value instanceof \DateTimeInterface) {
                $clean[$key] = $value->format('Y-m-d H:i:s');
            } else {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
