<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\TemplateKey;
use App\Models\Application;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;

/**
 * Invites a new student account to set its password (paid, awarded or admin-created students).
 */
final class StudentInvitationNotification extends TemplatedNotification implements ShouldBeEncrypted
{
    public function __construct(
        private readonly string $token,
        private readonly ?Application $application = null,
    ) {}

    public function templateKey(): TemplateKey
    {
        return TemplateKey::Welcome;
    }

    public function values(object $notifiable): array
    {
        $email = (string) data_get($notifiable, 'email');

        return [
            'first_name' => self::firstName((string) data_get($notifiable, 'name')),
            'programme' => $this->application?->loadMissing('programme')->programme->name,
            'login_link' => rtrim((string) config('app.frontend_url'), '/').'/password-reset/'.$this->token.'?email='.urlencode($email),
        ];
    }

    protected function greeting(object $notifiable): string
    {
        return sprintf('Welcome, %s!', (string) data_get($notifiable, 'name'));
    }
}
