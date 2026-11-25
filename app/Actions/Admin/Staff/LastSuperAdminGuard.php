<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Models\User;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * "The last platform manager cannot be deactivated or demoted." In AGENTS.md terms the platform manager is the
 * `super-admin`. Must be called inside a DB transaction so the row lock holds.
 */
final class LastSuperAdminGuard
{
    public const ROLE = 'super-admin';

    public function assertNotLast(User $target, string $action): void
    {
        $activeSuperAdminIds = User::query()
            ->where('is_active', true)
            ->role(self::ROLE)
            ->lockForUpdate()
            ->pluck('users.id')
            ->all();

        $targetIsActiveSuperAdmin = in_array($target->getKey(), $activeSuperAdminIds, true);

        if ($targetIsActiveSuperAdmin && count($activeSuperAdminIds) <= 1) {
            throw new ConflictHttpException("The last active super-admin cannot be {$action}.");
        }
    }
}
