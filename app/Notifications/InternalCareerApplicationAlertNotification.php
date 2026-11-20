<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CareerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued internal alert sent to HR when a career application is submitted.
 */
final class InternalCareerApplicationAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly CareerApplication $application,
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
            ->subject(sprintf('[Careers] New Application for %s (%s)', $this->application->role_code, $this->application->reference))
            ->greeting('Hello HR Team,')
            ->line('A new career application has been submitted.')
            ->line(sprintf('Reference: %s', $this->application->reference))
            ->line(sprintf('Candidate: %s <%s>', $this->application->name, $this->application->email))
            ->line(sprintf('Role Code: %s', $this->application->role_code))
            ->line(sprintf('CV Attached: %s', $this->application->cv_path !== null ? 'Yes' : 'No'));
    }
}
