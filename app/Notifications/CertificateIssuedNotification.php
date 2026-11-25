<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Certificate;
use App\Support\CertificateVerifyUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a learner their certificate has been issued (also sent for a reissue).
 */
final class CertificateIssuedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Certificate $certificate,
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
        $url = CertificateVerifyUrl::for($this->certificate->number);

        $mail = (new MailMessage)
            ->subject(sprintf('Your certificate %s — TFN Academy', $this->certificate->number))
            ->greeting(sprintf('Congratulations, %s!', $this->certificate->holder_name))
            ->line(sprintf('Your certificate for %s (%s) has been issued.', $this->certificate->programme->name ?? 'your programme', $this->certificate->level))
            ->line(sprintf('Certificate number: %s', $this->certificate->number));

        return $url !== null
            ? $mail->action('Verify your certificate', $url)
            : $mail->line('Anyone can confirm it using this number on our website.');
    }
}
