<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued internal alert sent to the contact mailbox when a new contact message arrives.
 */
final class InternalContactMessageAlertNotification extends Notification implements ShouldQueue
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
            ->subject(sprintf('[Contact] %s (%s)', $this->contactMessage->topic, $this->contactMessage->reference))
            ->greeting('Hello Team,')
            ->line('A new contact message has been submitted.')
            ->line(sprintf('Reference: %s', $this->contactMessage->reference))
            ->line(sprintf('From: %s <%s>', $this->contactMessage->name, $this->contactMessage->email))
            ->line(sprintf('Topic: %s', $this->contactMessage->topic))
            ->line($this->contactMessage->message);
    }
}
