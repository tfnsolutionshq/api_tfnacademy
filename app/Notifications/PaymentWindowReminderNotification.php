<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use App\Models\Payment;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Reminds an applicant that their payment window is about to expire.
 */
final class PaymentWindowReminderNotification extends TemplatedNotification
{
    public function __construct(
        public readonly Payment $payment,
        public readonly Application $application,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::PaymentExpiring;
    }

    public function values(object $notifiable): array
    {
        $this->application->loadMissing('programme');
        $expires = $this->payment->expires_at;

        return [
            'first_name' => self::firstName($this->application->name),
            'programme' => $this->application->programme->name ?? 'TFN Academy Programme',
            'amount' => Money::fromKobo($this->payment->amount_due_kobo, $this->payment->currency)->format(),
            'minutes_left' => $expires !== null && $expires->isFuture()
                ? (string) (int) ceil(now()->diffInSeconds($expires, true) / 60)
                : null,
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Hello %s,', $this->application->name);
    }

    protected function appendFixedLines(MailMessage $mail): void
    {
        if ($this->payment->narration !== null) {
            $mail->line(sprintf('Payment narration: %s', $this->payment->narration));
        }

        if ($this->payment->expires_at !== null) {
            $mail->line(sprintf('Your payment window expires on %s.', $this->payment->expires_at->format('d F Y, H:i T')));
        }
    }
}
