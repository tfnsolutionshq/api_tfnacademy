<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CorporateRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued internal alert sent to the corporate mailbox when a training proposal is requested.
 */
final class InternalCorporateRequestAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly CorporateRequest $corporateRequest,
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
            ->subject(sprintf('[Corporate] New Training Request: %s (%s)', $this->corporateRequest->organisation, $this->corporateRequest->reference))
            ->greeting('Hello Corporate Team,')
            ->line('A new corporate training proposal request has been submitted.')
            ->line(sprintf('Reference: %s', $this->corporateRequest->reference))
            ->line(sprintf('Organisation: %s (%s, team size: %s)', $this->corporateRequest->organisation, $this->corporateRequest->industry, $this->corporateRequest->team_size))
            ->line(sprintf('Contact: %s <%s> | %s', $this->corporateRequest->contact_name, $this->corporateRequest->email, $this->corporateRequest->phone))
            ->line(sprintf('Training Areas: %s', implode(', ', $this->corporateRequest->training_areas)))
            ->line(sprintf('Delivery Preference: %s', $this->corporateRequest->delivery_preference->value));
    }
}
