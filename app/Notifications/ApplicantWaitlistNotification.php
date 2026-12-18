<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\WaitlistEntry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation that someone is on a programme's waitlist.
 */
final class ApplicantWaitlistNotification extends Notification implements ShouldQueue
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
            ->subject(sprintf('You are on the waitlist for %s — TFN Academy', $programme))
            ->greeting(sprintf('Hello %s,', $this->entry->name))
            ->line(sprintf('You have joined the waitlist for %s.', $programme))
            ->line('No payment is needed. Joining the waitlist does not reserve a seat.')
            ->line('Our admissions team will contact you about the next intake.');
    }
}
