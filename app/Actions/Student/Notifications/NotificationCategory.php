<?php

declare(strict_types=1);

namespace App\Actions\Student\Notifications;

use App\Notifications\AssignmentGradedNotification;
use App\Notifications\StudentNoticeNotification;

/**
 * Maps a stored notification type to the category a learner sees. A type nobody listed here is `message`.
 */
final class NotificationCategory
{
    /**
     * @var array<string, list<string>>
     */
    public const TYPES = [
        'grade' => [AssignmentGradedNotification::class],
        'announcement' => [StudentNoticeNotification::ANNOUNCEMENT],
        'session' => [
            StudentNoticeNotification::SESSION_SCHEDULED,
            StudentNoticeNotification::SESSION_CHANGED,
            StudentNoticeNotification::SESSION_CANCELLED,
            'template.session_reminder',
        ],
        'payment' => ['template.payment_receipt', 'template.payment_expiring'],
        'allocation' => ['template.cohort_allocated'],
        'certificate' => ['template.certificate_issued'],
    ];

    public static function for(string $type): string
    {
        foreach (self::TYPES as $category => $types) {
            if (in_array($type, $types, true)) {
                return $category;
            }
        }

        return 'message';
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return [...array_keys(self::TYPES), 'message'];
    }
}
