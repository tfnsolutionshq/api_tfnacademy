<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\Cohort;
use App\Models\CohortFacilitator;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UnassignFacilitator
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Cohort $cohort, string $userId): void
    {
        DB::transaction(function () use ($actor, $cohort, $userId): void {
            $assignment = CohortFacilitator::query()
                ->where('cohort_id', $cohort->getKey())
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->first();

            if ($assignment === null) {
                return;
            }

            $assignment->delete();

            $this->audit->record(
                actor: $actor,
                action: 'facilitator.unassigned',
                target: $cohort,
                metadata: ['user_id' => $userId],
                text: "Removed a facilitator from cohort {$cohort->name}",
            );
        });
    }

    /**
     * Removes the user from every cohort (used when an account is deactivated or deleted).
     */
    public function everywhere(User $actor, User $facilitator): void
    {
        DB::transaction(function () use ($actor, $facilitator): void {
            $assignments = CohortFacilitator::query()->where('user_id', $facilitator->getKey())->lockForUpdate()->get();

            if ($assignments->isEmpty()) {
                return;
            }

            $assignments->each->delete();

            $this->audit->record(
                actor: $actor,
                action: 'facilitator.unassigned_all',
                target: $facilitator,
                metadata: ['cohort_ids' => $assignments->pluck('cohort_id')->all()],
                text: "Removed {$facilitator->name} from all cohorts",
            );
        });
    }
}
