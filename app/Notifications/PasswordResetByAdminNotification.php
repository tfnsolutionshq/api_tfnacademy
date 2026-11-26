<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Set-password link sent when an administrator resets a password.
 */
final class PasswordResetByAdminNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $token,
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
        $email = (string) data_get($notifiable, 'email');
        $url = rtrim((string) config('app.frontend_url'), '/').'/password-reset/'.$this->token.'?email='.urlencode($email);

        return (new MailMessage)
            ->subject('Reset your TFN Academy password')
            ->line('An administrator started a password reset for your account.')
            ->action('Set a new password', $url)
            ->line('This link expires in 60 minutes. If it has expired, use "Forgot password" on the sign-in page.');
    }
}
