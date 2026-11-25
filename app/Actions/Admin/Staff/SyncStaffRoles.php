<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Replaces a staff member's roles. Only a super-admin may grant or revoke `super-admin`,
 * and the last active super-admin can never be demoted.
 */
final class SyncStaffRoles
{
    public function __construct(
        private readonly LastSuperAdminGuard $guard,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  list<string>  $roles
     */
    public function handle(User $actor, User $staff, array $roles): User
    {
        return DB::transaction(function () use ($actor, $staff, $roles): User {
            $staff = User::query()->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();

            $before = $staff->getRoleNames()->sort()->values()->all();
            $wasSuperAdmin = in_array(LastSuperAdminGuard::ROLE, $before, true);
            $willBeSuperAdmin = in_array(LastSuperAdminGuard::ROLE, $roles, true);

            if ($wasSuperAdmin !== $willBeSuperAdmin && ! $actor->hasRole(LastSuperAdminGuard::ROLE)) {
                throw new AuthorizationException('Only a super-admin can assign or revoke the super-admin role.');
            }

            if ($wasSuperAdmin && ! $willBeSuperAdmin) {
                $this->guard->assertNotLast($staff, 'demoted');
            }

            if ($staff->is($actor) && $wasSuperAdmin && ! $willBeSuperAdmin) {
                throw new ConflictHttpException('You cannot remove your own super-admin role.');
            }

            // `student` is not a staff role and cannot be sent here, so changing staff roles must not drop it.
            if (in_array('student', $before, true)) {
                $roles[] = 'student';
            }

            $staff->syncRoles($roles);

            $after = collect($roles)->sort()->values()->all();

            $this->audit->record(
                actor: $actor,
                action: 'staff.roles_changed',
                target: $staff,
                metadata: ['before' => $before, 'after' => $after],
                text: "Changed roles for {$staff->name}",
            );

            return $staff->load('roles');
        });
    }
}
