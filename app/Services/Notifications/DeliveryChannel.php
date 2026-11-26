<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Models\NotificationDelivery;
use App\Notifications\TemplatedNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one channel and records the outcome. A failure is logged and rethrown so the queue retries it.
 */
abstract class DeliveryChannel
{
    public function send(object $notifiable, TemplatedNotification $notification): void
    {
        try {
            $skipped = $this->deliver($notifiable, $notification);
        } catch (Throwable $e) {
            $this->record($notifiable, $notification, 'failed', $e->getMessage());

            Log::warning('Notification delivery failed', [
                'template' => $notification->templateKey()->value,
                'channel' => $this->channel()->value,
                'exception' => $e::class,
            ]);

            throw $e;
        }

        $this->record($notifiable, $notification, $skipped === null ? 'sent' : 'skipped', $skipped);
    }

    abstract protected function channel(): NotificationChannel;

    /**
     * @return string|null why it was not sent, or null once sent
     */
    abstract protected function deliver(object $notifiable, TemplatedNotification $notification): ?string;

    /**
     * Masked address shown in the delivery log.
     */
    abstract protected function address(object $notifiable, TemplatedNotification $notification): ?string;

    private function record(object $notifiable, TemplatedNotification $notification, string $status, ?string $error): void
    {
        $delivery = NotificationDelivery::query()->firstOrNew([
            'notification_id' => $notification->id ?? (string) Str::uuid(),
            'channel' => $this->channel()->value,
            'recipient_id' => $notifiable instanceof Model ? $notifiable->getKey() : null,
        ]);

        $delivery->fill([
            'template_key' => $notification->templateKey()->value,
            'recipient_type' => $notifiable instanceof Model ? $notifiable->getMorphClass() : null,
            'recipient' => $this->address($notifiable, $notification),
            'status' => $status,
            // Provider errors can quote addresses and links.
            'error' => $error !== null ? Str::limit((string) preg_replace(['/\S+@\S+/', '#https?://\S+#'], ['[address]', '[link]'], $error), 480) : null,
            'attempts' => (int) $delivery->attempts + 1,
        ])->save();
    }
}
