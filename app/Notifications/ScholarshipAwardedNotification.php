<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use App\Models\Scholarship;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Notifies an applicant that their scholarship application has been awarded.
 */
final class ScholarshipAwardedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Application $application,
        public readonly Scholarship $scholarship,
        public readonly int $awardedPercent,
        public readonly ?string $discountCode = null,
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
        $programmeName = $this->application->programme->name ?? 'TFN Academy Programme';
        $isFull = $this->awardedPercent === 100;

        $mail = (new MailMessage)
            ->subject(sprintf('Congratulations — %s Awarded', $this->scholarship->name))
            ->greeting(sprintf('Congratulations, %s!', $this->application->name))
            ->line(sprintf(
                'We are pleased to inform you that your application for the %s has been awarded.',
                $this->scholarship->name,
            ));

        if ($isFull) {
            $mail->line(sprintf(
                'You have been awarded a full scholarship covering 100%% of the %s programme fee.',
                $programmeName,
            ))
                ->line('Our admissions team will assign you to an upcoming cohort and send you a confirmation shortly.');
        } else {
            $mail->line(sprintf(
                'You have been awarded a %d%% scholarship discount on your %s programme fee.',
                $this->awardedPercent,
                $programmeName,
            ))
                ->line('Your discount has been applied automatically to your application. Please complete your reduced payment to secure your seat.');
        }

        return $mail->line('If you have any questions, please contact our admissions team.');
    }
}
