<?php

declare(strict_types=1);

namespace App\Actions\Student\Notifications;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * Marks the learner's own notifications as read. Read state is the one student change that is not audited (it would
 * only add noise): see the Student-build rules.
 */
final class MarkOwnNotificationsRead
{
    public function __construct(
        private readonly ListOwnNotifications $own,
    ) {}

    public function one(User $user, string $id): DatabaseNotification
    {
        $notification = $this->own->find($user, $id) ?? abort(404);

        if ($notification->read_at === null) {
            // Conditional update, so two requests at once cannot disagree about when it was read.
            $this->own->query($user)->whereKey($id)->whereNull('read_at')->update(['read_at' => now()]);
        }

        return $notification->refresh();
    }

    public function all(User $user): int
    {
        return $this->own->query($user)->whereNull('read_at')->update(['read_at' => now()]);
    }
}
