<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells an applicant they are approved and how long their seat is held.
 */
final class ApplicationApprovedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Application $application,
        public readonly CarbonImmutable $holdExpiresAt,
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
        $programme = $this->application->programme->name ?? 'your programme';
        $until = $this->holdExpiresAt
            ->setTimezone((string) config('tfn.display_timezone', 'Africa/Lagos'))
            ->format('j M Y, g:i A T');

        return (new MailMessage)
            ->subject(sprintf('Your application is approved (%s)', $this->application->reference))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf('Your application for %s has been approved.', $programme))
            ->line(sprintf('We are holding a seat for you until %s.', $until))
            ->line(sprintf('Quote your application reference %s when you pay.', $this->application->reference))
            ->line('Contact admissions if you need help paying, or if the hold has passed.');
    }
}
