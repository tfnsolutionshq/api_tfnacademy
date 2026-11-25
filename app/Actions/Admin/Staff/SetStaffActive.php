<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Cohorts\UnassignFacilitator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Activates or deactivates a staff account. Deactivation revokes every API token immediately.
 */
final class SetStaffActive
{
    public function __construct(
        private readonly LastSuperAdminGuard $guard,
        private readonly AdminAudit $audit,
        private readonly UnassignFacilitator $facilitators,
    ) {}

    public function handle(User $actor, User $staff, bool $active): User
    {
        return DB::transaction(function () use ($actor, $staff, $active): User {
            $staff = User::query()->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();

            if ($staff->is_active === $active) {
                return $staff->load('roles');
            }

            if (! $active) {
                if ($staff->is($actor)) {
                    throw new ConflictHttpException('You cannot deactivate your own account.');
                }

                $this->guard->assertNotLast($staff, 'deactivated');
            }

            $staff->forceFill(['is_active' => $active])->save();

            if (! $active) {
                $staff->tokens()->delete();
                $this->facilitators->everywhere($actor, $staff);
            }

            $this->audit->record(
                actor: $actor,
                action: $active ? 'staff.activated' : 'staff.deactivated',
                target: $staff,
                metadata: ['email' => $staff->email],
                text: ($active ? 'Activated' : 'Deactivated')." staff account for {$staff->name}",
            );

            return $staff->load('roles');
        });
    }
}
