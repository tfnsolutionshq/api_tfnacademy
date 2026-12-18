<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Invites a new student account to set its password (paid, awarded or admin-created students).
 */
final class StudentInvitationNotification extends TemplatedNotification implements ShouldBeEncrypted
{
    public function __construct(
        public readonly string $token,
        private readonly ?Application $application = null,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::Welcome;
    }

    public function values(object $notifiable): array
    {
        return [
            'first_name' => self::firstName((string) data_get($notifiable, 'name')),
            'programme' => $this->application?->loadMissing('programme')->programme->name,
            'login_link' => rtrim((string) config('app.frontend_url'), '/').'/login',
        ];
    }

    /**
     * A new account has a random password, so the student has to set one first.
     */
    protected function appendFixedLines(MailMessage $mail): void
    {
        $mail->line('Use "Forgot password" on the login page to set your password.');
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Welcome, %s!', (string) data_get($notifiable, 'name'));
    }
}
