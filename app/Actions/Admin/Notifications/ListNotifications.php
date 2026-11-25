<?php

declare(strict_types=1);

namespace App\Actions\Admin\Notifications;

use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Query + list definition for GET /admin/notifications (always scoped to the caller's own notifications).
 */
final class ListNotifications
{
    /**
     * @return Builder<DatabaseNotification>
     */
    public function query(User $user): Builder
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->getKey());
    }

    public function unreadCount(User $user): int
    {
        return $this->query($user)->whereNull('read_at')->count();
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['type', 'data'],
            filters: [
                'read' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->whereNotNull('read_at')
                        : $query->whereNull('read_at'),
                    Filter::BOOLEAN_RULES,
                ),
                'type' => Filter::exact('type'),
            ],
            sorts: ['created_at' => 'created_at'],
            defaultSort: '-created_at',
        );
    }
}
