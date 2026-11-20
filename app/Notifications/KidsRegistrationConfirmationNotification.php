<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\KidsRegistration;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation email sent to the parent/guardian after Kids & Teens registration.
 */
final class KidsRegistrationConfirmationNotification extends Notification implements ShouldQueue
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
        $programmeName = $this->registration->programme->name ?? 'Kids & Teens Programme';

        return (new MailMessage)
            ->subject(sprintf('Kids & Teens Registration Received (%s) — TFN Academy', $this->registration->reference))
            ->greeting(sprintf('Hello %s,', $this->registration->parent_name))
            ->line(sprintf(
                'Thank you for registering %s for our %s track (%s).',
                $this->registration->child_first_name,
                $programmeName,
                $this->registration->age_group,
            ))
            ->line(sprintf('Your reference code is: %s', $this->registration->reference))
            ->line('Our admissions team will reach out shortly with schedule and onboarding details.');
    }
}
