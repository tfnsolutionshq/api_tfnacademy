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
 * Queued payment confirmation sent to the applicant with their cohort WhatsApp community link.
 */
final class ApplicantPaymentConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Payment $payment,
        public readonly Application $application,
        public readonly ?string $whatsappLink = null,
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

        $programmeName = $this->application->programme->name ?? 'TFN Academy Programme';
        $amountFormatted = Money::fromKobo($this->payment->amount_due_kobo, $this->payment->currency)->format();

        $mail = (new MailMessage)
            ->subject(sprintf('Payment Confirmed (%s) — TFN Academy', $this->payment->reference))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf('Your payment of %s for %s has been confirmed.', $amountFormatted, $programmeName))
            ->line(sprintf('Payment Reference: %s', $this->payment->reference))
            ->line(sprintf('Application Reference: %s', $this->application->reference));

        $hasCohort = $this->application->cohort_id !== null;

        if ($hasCohort) {
            $mail->line('Your seat in the cohort is now confirmed.');
        } else {
            $mail->line('Your payment has been received. Our admissions team will assign you to a cohort shortly and you will receive a confirmation email.');
        }

        if ($hasCohort && $this->whatsappLink !== null && $this->whatsappLink !== '' && $this->whatsappLink !== 'PLACEHOLDER') {
            $mail->line('Join your cohort WhatsApp community using the link below:')
                ->action('Join Cohort WhatsApp Group', $this->whatsappLink);
        }

        return $mail->line('You can download your official PDF receipt from your application status page.');
    }
}
