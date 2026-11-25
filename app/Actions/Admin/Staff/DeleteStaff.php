<?php

declare(strict_types=1);

namespace App\Actions\Admin\Staff;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Cohorts\UnassignFacilitator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Soft-deletes a staff account (history is preserved) and revokes its tokens.
 */
final class DeleteStaff
{
    public function __construct(
        private readonly LastSuperAdminGuard $guard,
        private readonly AdminAudit $audit,
        private readonly UnassignFacilitator $facilitators,
    ) {}

    public function handle(User $actor, User $staff): void
    {
        DB::transaction(function () use ($actor, $staff): void {
            $staff = User::query()->whereKey($staff->getKey())->lockForUpdate()->firstOrFail();

            if ($staff->is($actor)) {
                throw new ConflictHttpException('You cannot delete your own account.');
            }

            $this->guard->assertNotLast($staff, 'deleted');

            $staff->tokens()->delete();
            $this->facilitators->everywhere($actor, $staff);
            $staff->delete();

            $this->audit->record(
                actor: $actor,
                action: 'staff.deleted',
                target: $staff,
                metadata: ['email' => $staff->email],
                text: "Deleted staff account for {$staff->name}",
            );
        });
    }
}
