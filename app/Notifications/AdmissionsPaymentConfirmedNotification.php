<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued alert sent to admissions staff when an applicant payment is confirmed.
 */
final class AdmissionsPaymentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Payment $payment,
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
        $this->application->loadMissing(['programme', 'cohort']);

        $programmeName = $this->application->programme->name ?? 'Unknown programme';
        $amountFormatted = Money::fromKobo($this->payment->amount_due_kobo, $this->payment->currency)->format();

        return (new MailMessage)
            ->subject(sprintf('[Admissions] Payment Confirmed: %s (%s)', $this->application->reference, $this->payment->reference))
            ->greeting('Hello Admissions Team,')
            ->line('An enrolment payment has been confirmed.')
            ->line(sprintf('Payment Reference: %s', $this->payment->reference))
            ->line(sprintf('Application Reference: %s', $this->application->reference))
            ->line(sprintf('Applicant: %s (%s)', $this->application->name, $this->application->email))
            ->line(sprintf('Programme: %s (%s)', $programmeName, $this->application->starting_point->value))
            ->line(sprintf('Amount Paid: %s (%s)', $amountFormatted, $this->payment->method->value));
    }
}
