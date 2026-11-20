<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\ApplicationType;
use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued alert sent to admissions staff when a new application is submitted.
 */
final class AdmissionsNewApplicationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Application $application,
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
        $this->application->loadMissing(['programme', 'scholarship']);

        $programmeName = $this->application->programme->name ?? 'Unknown programme';

        $mail = (new MailMessage)
            ->subject(sprintf('[Admissions] New %s application: %s', ucfirst($this->application->type->value), $this->application->reference))
            ->greeting('Hello Admissions Team,')
            ->line(sprintf('A new %s application has been submitted.', $this->application->type->value))
            ->line(sprintf('Reference: %s', $this->application->reference))
            ->line(sprintf('Applicant: %s', $this->application->name))
            ->line(sprintf('Programme: %s (%s)', $programmeName, $this->application->starting_point->value));

        if ($this->application->type === ApplicationType::Scholarship && $this->application->scholarship !== null) {
            $mail->line(sprintf(
                'Scholarship: %s (%d%%)',
                $this->application->scholarship->name,
                $this->application->scholarship->percent,
            ));
        }

        return $mail->line('Please review the application in the admissions portal.');
    }
}
