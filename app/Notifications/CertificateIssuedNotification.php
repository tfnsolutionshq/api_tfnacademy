<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Certificate;
use App\Support\CertificateVerifyUrl;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells a learner their certificate has been issued (also sent for a reissue).
 */
final class CertificateIssuedNotification extends TemplatedNotification
{
    public function __construct(
        public readonly Certificate $certificate,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::CertificateIssued;
    }

    public function values(object $notifiable): array
    {
        $this->certificate->loadMissing('programme');

        return [
            'first_name' => self::firstName($this->certificate->holder_name),
            'programme' => $this->certificate->programme->name ?? 'your programme',
            'cert_link' => CertificateVerifyUrl::for($this->certificate->number),
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Congratulations, %s!', $this->certificate->holder_name);
    }

    protected function subjectSuffix(): string
    {
        return "({$this->certificate->number})";
    }

    protected function appendFixedLines(MailMessage $mail): void
    {
        $mail->line(sprintf('Level: %s', $this->certificate->level))
            ->line(sprintf('Certificate number: %s', $this->certificate->number));

        if (CertificateVerifyUrl::for($this->certificate->number) === null) {
            $mail->line('Anyone can confirm it using this number on our website.');
        }
    }
}
