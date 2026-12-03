<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Programmes\FlushPublicCatalogueCache;
use App\Enums\CohortStatus;
use App\Enums\FacilitatorRole;
use App\Enums\ProgrammeStatus;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cohorts are created as drafts: an open cohort with a start date immediately becomes the programme's
 * public intake, so opening is a separate, deliberate step.
 */
final class CreateCohort
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly AssignFacilitator $assignFacilitator,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, array $data, ?string $leadFacilitatorId = null): Cohort
    {
        return DB::transaction(function () use ($actor, $data, $leadFacilitatorId): Cohort {
            $programme = Programme::query()->whereKey($data['programme_id'])->lockForUpdate()->firstOrFail();

            if ($programme->status !== ProgrammeStatus::Published) {
                throw new ConflictHttpException('Cohorts can only be created for published programmes.');
            }

            $cohort = Cohort::query()->create([
                ...$data,
                'seats_reserved' => 0,
                'seats_taken' => 0,
                'currency' => (string) config('tfn.currency', 'NGN'),
                'status' => CohortStatus::Draft,
            ]);

            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'cohort.created',
                target: $cohort,
                metadata: ['programme_id' => $programme->getKey(), 'capacity' => $cohort->seats_total],
                text: "Created cohort {$cohort->name} for {$programme->name}",
            );

            if ($leadFacilitatorId !== null) {
                $this->assignFacilitator->handle($actor, $cohort, $leadFacilitatorId, FacilitatorRole::Lead);
            }

            return $cohort;
        });
    }
}
