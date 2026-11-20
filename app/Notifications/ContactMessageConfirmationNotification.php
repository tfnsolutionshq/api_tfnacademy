<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation email sent to the sender of a contact message.
 */
final class ContactMessageConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ContactMessage $contactMessage,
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
            ->subject(sprintf('We Received Your Message (%s) — TFN Academy', $this->contactMessage->reference))
            ->greeting(sprintf('Hello %s,', $this->contactMessage->name))
            ->line(sprintf('Thank you for contacting TFN Academy regarding "%s".', $this->contactMessage->topic))
            ->line(sprintf('Your reference code is: %s', $this->contactMessage->reference))
            ->line('A member of our team will review your message and respond soon.');
    }
}
