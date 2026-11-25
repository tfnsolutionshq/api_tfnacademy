<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use App\Models\Scholarship;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites a scholarship applicant to take the aptitude test.
 */
final class ScholarshipTestInviteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Application $application,
        public readonly Scholarship $scholarship,
        public readonly int $durationMinutes,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(sprintf('%s — Aptitude Test', $this->scholarship->name))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf(
                'You have been invited to take the aptitude test for the %s.',
                $this->scholarship->name,
            ))
            ->line(sprintf('The test takes approximately %d minutes.', $this->durationMinutes))
            ->line('Our team will be in touch with the test link and instructions. Please watch your inbox.')
            ->line('If you have any questions, please contact our admissions team.');
    }
}
