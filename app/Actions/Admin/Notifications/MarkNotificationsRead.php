<?php

declare(strict_types=1);

namespace App\Actions\Admin\Notifications;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;

/**
 * Marks the caller's own notifications as read (one, or all).
 */
final class MarkNotificationsRead
{
    public function __construct(
        private readonly ListNotifications $listNotifications,
        private readonly AdminAudit $audit,
    ) {}

    public function one(User $user, string $notificationId): DatabaseNotification
    {
        return DB::transaction(function () use ($user, $notificationId): DatabaseNotification {
            $notification = $this->listNotifications->query($user)->whereKey($notificationId)->firstOrFail();

            if ($notification->read_at === null) {
                $notification->markAsRead();

                $this->audit->record(
                    actor: $user,
                    action: 'notification.read',
                    target: $user,
                    metadata: ['notification_id' => $notification->id],
                    text: 'Marked a notification as read',
                    kind: AuditKind::System,
                );
            }

            return $notification->refresh();
        });
    }

    public function all(User $user): int
    {
        return DB::transaction(function () use ($user): int {
            $count = $this->listNotifications->query($user)->whereNull('read_at')->update(['read_at' => now()]);

            $this->audit->record(
                actor: $user,
                action: 'notification.read_all',
                target: $user,
                metadata: ['count' => $count],
                text: "Marked {$count} notifications as read",
                kind: AuditKind::System,
            );

            return $count;
        });
    }
}
