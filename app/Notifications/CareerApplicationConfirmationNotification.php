<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CareerApplication;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation email sent to a candidate who applies via the careers form.
 */
final class CareerApplicationConfirmationNotification extends Notification implements ShouldQueue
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
            ->subject(sprintf('Career Application Received (%s) — TFN Academy', $this->application->reference))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf('Thank you for applying for the "%s" role at TFN Academy.', $this->application->role_code))
            ->line(sprintf('Your application reference is: %s', $this->application->reference))
            ->line('Our HR team will review your application and contact shortlisted candidates.');
    }
}
