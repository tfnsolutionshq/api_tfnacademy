<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\HubBookingStatus;
use App\Models\HubBooking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a customer their hub booking was confirmed or cancelled. Internal cancel reasons are not included.
 */
final class HubBookingStatusNotification extends Notification implements ShouldQueue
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
        $booking = $this->booking->loadMissing('space');
        $cancelled = $booking->status === HubBookingStatus::Cancelled;
        $verb = $cancelled ? 'cancelled' : 'confirmed';

        $mail = (new MailMessage)
            ->subject(sprintf('TFN Hub booking %s (%s)', $verb, $booking->reference))
            ->greeting(sprintf('Hello %s,', $booking->name))
            ->line(sprintf('Your TFN Hub booking for %s has been %s.', $booking->space->name, $verb))
            ->line(sprintf('Reference: %s', $booking->reference))
            ->line(sprintf(
                'Schedule: %s %s to %s %s',
                $booking->start_date->format('Y-m-d'),
                $booking->start_time,
                $booking->end_date->format('Y-m-d'),
                $booking->end_time,
            ));

        if ($cancelled) {
            return $booking->paid_at !== null
                ? $mail->line('Our hub team will contact you about your refund.')
                : $mail->line('Please contact us if you would like to arrange another time.');
        }

        return $mail->line('We look forward to seeing you.');
    }
}
