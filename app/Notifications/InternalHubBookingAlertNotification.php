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
 * Queued internal alert sent to the TFN Hub team when a new booking request is submitted.
 */
final class InternalHubBookingAlertNotification extends Notification implements ShouldQueue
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
            ->subject(sprintf('[TFN Hub] New Booking Request: %s (%s)', $this->booking->space->name, $this->booking->reference))
            ->greeting('Hello TFN Hub Team,')
            ->line('A new hub space booking request requires review and confirmation.')
            ->line(sprintf('Reference: %s | Space: %s | Plan: %s', $this->booking->reference, $this->booking->space->name, $this->booking->plan->label()))
            ->line(sprintf('Requester: %s (%s, %s)', $this->booking->name, $this->booking->email, $this->booking->phone))
            ->line(sprintf(
                'Dates: %s %s to %s %s | Units: %d | Guests: %d | Seats: %d | Total: %s',
                $this->booking->start_date->format('Y-m-d'),
                $this->booking->start_time,
                $this->booking->end_date->format('Y-m-d'),
                $this->booking->end_time,
                $this->booking->units,
                $this->booking->guests,
                $this->booking->seats,
                $total,
            ))
            ->line('Please review and confirm or cancel this booking.');
    }
}
