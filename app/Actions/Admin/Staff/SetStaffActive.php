<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Cohorts\UnassignFacilitator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Activates or deactivates an account (staff, or a student/facilitator named by `$subject`). Deactivation revokes every API token immediately.
 */
final class SetStaffActive
{
    public function __construct(
        private readonly LastSuperAdminGuard $guard,
        private readonly AdminAudit $audit,
        private readonly UnassignFacilitator $facilitators,
    ) {}

    public function handle(User $actor, User $staff, bool $active, string $subject = 'staff'): User
    {
        return DB::transaction(function () use ($actor, $staff, $active, $subject): User {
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
                action: $subject.($active ? '.activated' : '.deactivated'),
                target: $staff,
                metadata: ['email' => $staff->email],
                text: ($active ? 'Activated' : 'Deactivated')." {$subject} account for {$staff->name}",
            );

            return $staff->load('roles');
        });
    }
}
