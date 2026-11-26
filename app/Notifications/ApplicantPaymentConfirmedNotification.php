<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Queued payment confirmation sent to the applicant with their cohort WhatsApp community link.
 */
final class ApplicantPaymentConfirmedNotification extends TemplatedNotification
{
    public function __construct(
        public readonly Payment $payment,
        public readonly Application $application,
        public readonly ?string $whatsappLink = null,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::PaymentReceipt;
    }

    public function values(object $notifiable): array
    {
        $this->application->loadMissing('programme');

        return [
            'first_name' => self::firstName($this->application->name),
            'programme' => $this->application->programme->name ?? 'TFN Academy Programme',
            'amount' => Money::fromKobo($this->payment->amount_due_kobo, $this->payment->currency)->format(),
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Hello %s,', $this->application->name);
    }

    protected function subjectSuffix(): string
    {
        return "({$this->payment->reference})";
    }

    protected function appendFixedLines(MailMessage $mail): void
    {
        $mail->line(sprintf('Payment Reference: %s', $this->payment->reference))
            ->line(sprintf('Application Reference: %s', $this->application->reference));

        $hasCohort = $this->application->cohort_id !== null;

        $mail->line($hasCohort
            ? 'Your seat in the cohort is now confirmed.'
            : 'Your payment has been received. Our admissions team will assign you to a cohort shortly and you will receive a confirmation email.');

        if ($hasCohort && $this->whatsappLink !== null && $this->whatsappLink !== '' && $this->whatsappLink !== 'PLACEHOLDER') {
            $mail->line('Join your cohort WhatsApp community using the link below:')
                ->action('Join Cohort WhatsApp Group', $this->whatsappLink);
        }

        $mail->line('You can download your official PDF receipt from your application status page.');
    }
}
