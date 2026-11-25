<?php

declare(strict_types=1);

namespace App\Actions\Admin\People;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Keeps the student and facilitator endpoints away from accounts that also have other access, so that
 * `students.update` / `facilitators.update` can never be used to lock out or take over a staff account.
 * This limits what the target may hold; the caller's permission is checked on the route.
 */
final class AccountBoundary
{
    public const STUDENT = ['student'];

    public const FACILITATOR = ['instructor', 'student'];

    /**
     * @param  list<string>  $allowedRoles
     */
    public function assertOnly(User $target, array $allowedRoles): void
    {
        if ($target->roles()->whereNotIn('name', $allowedRoles)->exists() || $target->permissions()->exists()) {
            throw new AuthorizationException('This account has other access. Manage it through the staff endpoints.');
        }
    }
}
