<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\WaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued alert to the admissions mailbox about a new waitlist entry.
 */
final class AdmissionsNewWaitlistEntryNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly WaitlistEntry $entry,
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
        $programme = (string) $this->entry->programme?->name;

        return (new MailMessage)
            ->subject(sprintf('[Waitlist] %s', $programme))
            ->greeting('Hello Team,')
            ->line(sprintf('Someone joined the waitlist for %s.', $programme))
            ->line(sprintf('Name: %s', $this->entry->name))
            ->line(sprintf('Email: %s', $this->entry->email))
            ->line(sprintf('Phone: %s', $this->entry->phone));
    }
}
