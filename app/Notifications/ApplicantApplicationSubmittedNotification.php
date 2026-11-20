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
 * Queued confirmation notification sent to the applicant upon submission.
 */
final class ApplicantApplicationSubmittedNotification extends Notification implements ShouldQueue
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
        $this->application->loadMissing(['programme', 'scholarship', 'scholarshipDetail']);

        $programmeName = $this->application->programme->name ?? 'TFN Academy Programme';
        $mail = (new MailMessage)
            ->subject(sprintf('Application Received (%s) — TFN Academy', $this->application->reference))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf(
                'We have received your %s application for %s.',
                $this->application->type->value,
                $programmeName,
            ))
            ->line(sprintf('Your application reference is: %s', $this->application->reference));

        if ($this->application->type === ApplicationType::Scholarship) {
            $scholarshipName = $this->application->scholarship->name ?? 'Scholarship';
            $dueAt = $this->application->scholarshipDetail?->decision_due_at
                ?->setTimezone((string) config('tfn.display_timezone', 'Africa/Lagos'))
                ->format('D, j M Y');

            $mail->line(sprintf('Scholarship track: %s.', $scholarshipName))
                ->line('Next step: you will receive a link to complete our 45-minute online aptitude test.');

            if ($dueAt !== null) {
                $mail->line(sprintf('Expected decision by: %s (within 5 working days).', $dueAt));
            }
        } else {
            $mail->line('Next step: proceed to payment to reserve your seat in the cohort.');
        }

        return $mail->line('Keep your reference number safe; you can use it with your email address to check your application status.');
    }
}
