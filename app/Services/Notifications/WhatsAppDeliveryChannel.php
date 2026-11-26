<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Notifications\TemplatedNotification;
use App\Services\WhatsApp\WhatsAppSender;
use App\Support\Integrations;

final class WhatsAppDeliveryChannel extends DeliveryChannel
{
    protected function channel(): NotificationChannel
    {
        return NotificationChannel::WhatsApp;
    }

    protected function deliver(object $notifiable, TemplatedNotification $notification): ?string
    {
        if (! Integrations::enabled('whatsapp')) {
            return 'WhatsApp is switched off.';
        }

        $sender = app(WhatsAppSender::class);

        if (! $sender->configured()) {
            return 'No WhatsApp provider is connected.';
        }

        $phone = $notification->phoneFor($notifiable);

        if ($phone === null) {
            return 'No phone number.';
        }

        $message = $notification->plainText($notifiable);
        $sender->send($phone, $message['title']."\n".$message['body']);

        return null;
    }

    protected function address(object $notifiable, TemplatedNotification $notification): ?string
    {
        $phone = $notification->phoneFor($notifiable);

        return $phone !== null ? '***'.substr($phone, -4) : null;
    }
}
