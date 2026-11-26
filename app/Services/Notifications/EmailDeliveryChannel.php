<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Notifications\TemplatedNotification;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Support\Str;

final class EmailDeliveryChannel extends DeliveryChannel
{
    public function __construct(
        private readonly MailChannel $mail,
    ) {}

    protected function channel(): NotificationChannel
    {
        return NotificationChannel::Email;
    }

    protected function deliver(object $notifiable, TemplatedNotification $notification): ?string
    {
        if ($this->email($notifiable) === null) {
            return 'No email address.';
        }

        $this->mail->send($notifiable, $notification);

        return null;
    }

    protected function address(object $notifiable, TemplatedNotification $notification): ?string
    {
        $email = $this->email($notifiable);

        return $email !== null ? Str::substr($email, 0, 1).'***@'.Str::after($email, '@') : null;
    }

    private function email(object $notifiable): ?string
    {
        $email = data_get($notifiable, 'email');

        return is_string($email) && trim($email) !== '' ? trim($email) : null;
    }
}
