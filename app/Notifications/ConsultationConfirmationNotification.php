<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ConsultationRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation email sent to an employer who requests a talent consultation.
 */
final class ConsultationConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ConsultationRequest $consultation,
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
            ->subject(sprintf('Talent Consultation Request Received (%s) — TFN Academy', $this->consultation->reference))
            ->greeting(sprintf('Hello %s,', $this->consultation->name))
            ->line(sprintf(
                'Thank you for requesting a hire-talent consultation for %s.',
                $this->consultation->company,
            ))
            ->line(sprintf('Your reference code is: %s', $this->consultation->reference))
            ->line('Our talent placement team will contact you shortly to discuss matching candidates.');
    }
}
