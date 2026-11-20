<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\KidsRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued internal alert sent to admissions when a Kids & Teens registration is submitted.
 */
final class InternalKidsRegistrationAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly KidsRegistration $registration,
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
        $this->registration->loadMissing('programme');
        $programmeName = $this->registration->programme->name ?? 'Unknown programme';

        return (new MailMessage)
            ->subject(sprintf('[Admissions] New Kids & Teens Registration: %s', $this->registration->reference))
            ->greeting('Hello Admissions Team,')
            ->line('A new Kids & Teens registration of interest has been submitted.')
            ->line(sprintf('Reference: %s', $this->registration->reference))
            ->line(sprintf('Parent/Guardian: %s', $this->registration->parent_name))
            ->line(sprintf('Child First Name: %s (%s)', $this->registration->child_first_name, $this->registration->age_group))
            ->line(sprintf('Programme: %s', $programmeName))
            ->line('Please follow up with the parent/guardian.');
    }
}
