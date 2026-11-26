<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use App\Models\ClassSession;

/**
 * Reminds a learner of a class in the next 24 hours. Sent by the scheduler when staff switch it on.
 */
final class SessionReminderNotification extends TemplatedNotification
{
    public function __construct(
        public readonly Application $application,
        public readonly ClassSession $session,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::SessionReminder;
    }

    public function values(object $notifiable): array
    {
        $this->application->loadMissing('programme');
        $this->session->loadMissing('cohort');
        $starts = $this->session->starts_at->setTimezone((string) config('tfn.display_timezone', 'Africa/Lagos'));

        return [
            'first_name' => self::firstName($this->application->name),
            'programme' => $this->application->programme->name ?? 'TFN Academy',
            'cohort_name' => $this->session->cohort->name ?? '',
            'start_date' => $starts->format('d F Y'),
            'time' => $starts->format('H:i'),
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Hello %s,', $this->application->name);
    }
}
