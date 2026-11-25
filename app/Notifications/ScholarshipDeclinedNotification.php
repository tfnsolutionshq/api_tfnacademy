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
 * Notifies an applicant that their scholarship application has been declined.
 */
final class ScholarshipDeclinedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Application $application,
        public readonly Scholarship $scholarship,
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
        $programmeName = $this->application->programme->name ?? 'TFN Academy Programme';

        return (new MailMessage)
            ->subject(sprintf('Update on Your %s Application', $this->scholarship->name))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf(
                'Thank you for applying for the %s.',
                $this->scholarship->name,
            ))
            ->line(sprintf(
                'After careful review, we are unable to offer you this scholarship at this time for your %s application.',
                $programmeName,
            ))
            ->line('We encourage you to explore our other programmes and funding options. Please do not hesitate to reach out to our team if you have any questions.');
    }
}
