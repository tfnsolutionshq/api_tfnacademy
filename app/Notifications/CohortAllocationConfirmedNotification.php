<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use App\Models\Cohort;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifies a learner that they have been assigned to a cohort from the allocation queue.
 */
final class CohortAllocationConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Application $application,
        public readonly Cohort $cohort,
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
        $mail = (new MailMessage)
            ->subject(sprintf('Cohort Confirmed — %s', $this->cohort->name))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf(
                'You have been assigned to the %s cohort for %s.',
                $this->cohort->name,
                $this->application->programme->name ?? 'TFN Academy',
            ));

        if ($this->cohort->start_date !== null) {
            $mail->line(sprintf('Start date: %s', $this->cohort->start_date->format('d F Y')));
        }

        $whatsapp = $this->cohort->whatsapp_link;
        if (is_string($whatsapp) && trim($whatsapp) !== '' && $whatsapp !== 'PLACEHOLDER') {
            $mail->line('Join your cohort WhatsApp community:')
                ->action('Join WhatsApp Group', trim($whatsapp));
        }

        return $mail->line('If you have any questions, please contact our admissions team.');
    }
}
