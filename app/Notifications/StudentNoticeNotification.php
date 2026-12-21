<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A short in-app notice to a learner about their own cohort (a new announcement, a session scheduled, changed or
 * cancelled). Fixed wording, in-app only: it carries no email, phone number or other person's details. It is sent from a
 * queued job (see NotifyCohortLearners), so it does not queue again.
 */
final class StudentNoticeNotification extends Notification
{
    public const ANNOUNCEMENT = 'student.announcement';

    public const SESSION_SCHEDULED = 'student.session_scheduled';

    public const SESSION_CHANGED = 'student.session_changed';

    public const SESSION_CANCELLED = 'student.session_cancelled';

    /**
     * @param  array{kind: string, id: string}|null  $link
     */
    public function __construct(
        public readonly string $type,
        public readonly string $category,
        public readonly string $title,
        public readonly string $body,
        public readonly ?array $link = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'body' => $this->body,
            'link' => $this->link,
        ];
    }
}
