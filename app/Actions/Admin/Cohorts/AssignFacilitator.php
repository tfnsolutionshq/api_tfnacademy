<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\FacilitatorRole;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssignFacilitator
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly EligibleFacilitators $eligible,
    ) {}

    public function handle(User $actor, Cohort $cohort, string $userId, FacilitatorRole $role): void
    {
        DB::transaction(function () use ($actor, $cohort, $userId, $role): void {
            $user = $this->eligible->query()->whereKey($userId)->lockForUpdate()->first();

            if ($user === null) {
                throw ValidationException::withMessages(['user_id' => ['Choose an active facilitator account.']]);
            }

            $assignment = CohortFacilitator::query()->firstOrNew([
                'cohort_id' => $cohort->getKey(),
                'user_id' => $user->getKey(),
            ]);
            $assignment->role = $role;

            if ($assignment->exists && ! $assignment->isDirty()) {
                return;
            }

            $assignment->save();

            $this->audit->record(
                actor: $actor,
                action: 'facilitator.assigned',
                target: $cohort,
                metadata: ['user_id' => $user->getKey(), 'role' => $role->value],
                text: "Assigned {$user->name} to cohort {$cohort->name}",
            );
        });
    }
}
