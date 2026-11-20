<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\ConsultationRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued internal alert sent to business development/talent placement on consultation submission.
 */
final class InternalConsultationAlertNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly ConsultationRequest $consultation,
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
            ->subject(sprintf('[Hire Talent] New Consultation Request: %s (%s)', $this->consultation->company, $this->consultation->reference))
            ->greeting('Hello Talent Team,')
            ->line('A new hire-talent consultation request has been submitted.')
            ->line(sprintf('Reference: %s', $this->consultation->reference))
            ->line(sprintf('Company: %s | Contact: %s', $this->consultation->company, $this->consultation->name))
            ->line(sprintf('Need: %s | Engagement: %s | Budget: %s', $this->consultation->need, $this->consultation->engagement_type, $this->consultation->budget_range))
            ->line('Please review and assign this consultation.');
    }
}
