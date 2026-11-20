<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\HubBooking;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation email sent to a requester after submitting a TFN Hub booking request.
 */
final class HubBookingConfirmationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly HubBooking $booking,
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
        $this->booking->loadMissing('space');
        $total = Money::fromKobo($this->booking->total_kobo, $this->booking->currency)->format();

        return (new MailMessage)
            ->subject(sprintf('TFN Hub Booking Request Received (%s)', $this->booking->reference))
            ->greeting(sprintf('Hello %s,', $this->booking->name))
            ->line(sprintf(
                'We have received your TFN Hub booking request for %s (%s plan).',
                $this->booking->space->name,
                $this->booking->plan->label(),
            ))
            ->line(sprintf('Reference: %s', $this->booking->reference))
            ->line(sprintf(
                'Schedule: %s %s to %s %s',
                $this->booking->start_date->format('Y-m-d'),
                $this->booking->start_time,
                $this->booking->end_date->format('Y-m-d'),
                $this->booking->end_time,
            ))
            ->line(sprintf('Estimated total: %s (status: %s)', $total, $this->booking->status->value))
            ->line('Our hub team will review availability and contact you to confirm your reservation.');
    }
}
