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
 * Reminds an applicant that their payment window is about to expire.
 */
final class PaymentWindowReminderNotification extends Notification implements ShouldQueue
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
        $programmeName = $this->application->programme->name ?? 'TFN Academy Programme';
        $amountFormatted = Money::fromKobo($this->payment->amount_due_kobo, $this->payment->currency)->format();

        $mail = (new MailMessage)
            ->subject(sprintf('Payment Reminder — %s', $programmeName))
            ->greeting(sprintf('Hello %s,', $this->application->name))
            ->line(sprintf(
                'This is a reminder that your payment of %s for %s is still outstanding.',
                $amountFormatted,
                $programmeName,
            ));

        if ($this->payment->narration !== null) {
            $mail->line(sprintf('Payment narration: %s', $this->payment->narration));
        }

        if ($this->payment->expires_at !== null) {
            $mail->line(sprintf(
                'Your payment window expires on %s.',
                $this->payment->expires_at->format('d F Y, H:i T'),
            ));
        }

        return $mail->line('Please complete your payment to secure your seat. Contact us if you need assistance.');
    }
}
