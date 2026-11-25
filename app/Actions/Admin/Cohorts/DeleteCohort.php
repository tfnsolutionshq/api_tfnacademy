<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Programmes\FlushPublicCatalogueCache;
use App\Enums\CohortStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class DeleteCohort
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Cohort $cohort): void
    {
        DB::transaction(function () use ($actor, $cohort): void {
            $cohort = Cohort::query()->whereKey($cohort->getKey())->lockForUpdate()->firstOrFail();

            $inUse = in_array($cohort->status, [CohortStatus::Running, CohortStatus::Completed], true)
                || $cohort->seats_reserved + $cohort->seats_taken > 0
                || $cohort->seatReservations()->exists()
                || $cohort->enrolments()->exists()
                || Application::withTrashed()->where('cohort_id', $cohort->getKey())->exists();

            if ($inUse) {
                throw new ConflictHttpException('This cohort has learners or history and cannot be deleted.');
            }

            $cohort->facilitators()->get()->each->delete();
            $cohort->delete();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'cohort.deleted',
                target: $cohort,
                metadata: ['programme_id' => $cohort->programme_id],
                text: "Deleted cohort {$cohort->name}",
            );
        });
    }
}
