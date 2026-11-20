<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\CorporateRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued confirmation email sent after a corporate training proposal request is submitted.
 */
final class CorporateRequestConfirmationNotification extends Notification implements ShouldQueue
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
            ->subject(sprintf('Corporate Training Request Received (%s) — TFN Academy', $this->corporateRequest->reference))
            ->greeting(sprintf('Hello %s,', $this->corporateRequest->contact_name))
            ->line(sprintf(
                'We have received your corporate training request for %s.',
                $this->corporateRequest->organisation,
            ))
            ->line(sprintf('Your reference code is: %s', $this->corporateRequest->reference))
            ->line('Our corporate training team will review your focus areas and reach out to schedule a consultation.');
    }
}
