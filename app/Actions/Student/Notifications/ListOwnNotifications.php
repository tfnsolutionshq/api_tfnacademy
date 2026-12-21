<?php

declare(strict_types=1);

namespace App\Actions\Student\Notifications;

use App\Models\User;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Validation\Rule;

/**
 * The signed-in learner's own notifications. Every query is scoped to the caller, so someone else's notice is simply
 * not found.
 */
final class ListOwnNotifications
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

    public function find(User $user, string $id): ?DatabaseNotification
    {
        return $this->query($user)->whereKey($id)->first();
    }

    public function unreadCount(User $user): int
    {
        return $this->query($user)->whereNull('read_at')->count();
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['data'],
            filters: [
                'read' => Filter::custom(
                    static fn (Builder $query, mixed $value): Builder => filter_var($value, FILTER_VALIDATE_BOOLEAN)
                        ? $query->whereNotNull('read_at')
                        : $query->whereNull('read_at'),
                    Filter::BOOLEAN_RULES,
                ),
                'category' => Filter::custom(
                    static function (Builder $query, mixed $value): Builder {
                        $category = (string) $value;
                        $known = array_merge(...array_values(NotificationCategory::TYPES));

                        return $category === 'message'
                            ? $query->whereNotIn('type', $known)
                            : $query->whereIn('type', NotificationCategory::TYPES[$category] ?? []);
                    },
                    ['string', Rule::in(NotificationCategory::names())],
                ),
            ],
            sorts: ['created_at' => 'created_at'],
            defaultSort: '-created_at',
        );
    }
}
