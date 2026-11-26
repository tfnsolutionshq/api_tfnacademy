<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Notifications\TemplatedNotification;
use Illuminate\Support\Str;

/**
 * Writes to the student's own notification list (GET /api/v1/me/notifications).
 */
final class InAppDeliveryChannel extends DeliveryChannel
{
    protected function channel(): NotificationChannel
    {
        return NotificationChannel::InApp;
    }

    protected function deliver(object $notifiable, TemplatedNotification $notification): ?string
    {
        $user = $notification->accountFor($notifiable);

        if ($user === null) {
            return 'The recipient has no account.';
        }

        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'template.'.$notification->templateKey()->value,
            'data' => $notification->plainText($notifiable),
        ]);

        return null;
    }

    protected function address(object $notifiable, TemplatedNotification $notification): ?string
    {
        return $notification->accountFor($notifiable)?->name;
    }
}
