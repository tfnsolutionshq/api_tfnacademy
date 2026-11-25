<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\Application;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invites a new student account to set its password (paid, awarded or admin-created students).
 */
final class StudentInvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $token,
        private readonly ?Application $application = null,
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

        $programmeName = $this->application?->programme->name;
        $context = $programmeName !== null
            ? sprintf('A student account has been created for you in connection with your %s application.', $programmeName)
            : 'A student account has been created for you at TFN Academy.';

        return (new MailMessage)
            ->subject('Your TFN Academy student account')
            ->greeting(sprintf('Welcome, %s!', (string) data_get($notifiable, 'name')))
            ->line($context)
            ->line('Set your password to access your student portal.')
            ->action('Set your password', $url)
            ->line('This link expires in 60 minutes. If it has expired, use "Forgot password" on the sign-in page.');
    }
}
