<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use App\Support\FrontendUrl;
use App\Support\Templates\TemplateRenderer;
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
            'set_password_link' => FrontendUrl::setPassword($this->token, (string) data_get($notifiable, 'email')),
            'login_link' => FrontendUrl::login(),
        ];
    }

    /**
     * A new account has a random password, so the student has to set one first. If staff edited the wording and
     * dropped the set-password link, the button is added here so the invitation never goes out without it.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $mail = parent::toMail($notifiable);

        if (! in_array('set_password_link', TemplateRenderer::placeholders($this->wording()->body), true)) {
            $mail->action('Set your password', (string) $this->values($notifiable)['set_password_link']);
        }

        return $mail;
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Welcome, %s!', (string) data_get($notifiable, 'name'));
    }
}
