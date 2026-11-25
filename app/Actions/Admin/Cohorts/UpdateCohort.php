<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Programmes\FlushPublicCatalogueCache;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class UpdateCohort
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, Cohort $cohort, array $data): Cohort
    {
        return DB::transaction(function () use ($actor, $cohort, $data): Cohort {
            $cohort = Cohort::query()->whereKey($cohort->getKey())->lockForUpdate()->firstOrFail();
            $cohort->fill($data);

            $changed = array_keys($cohort->getDirty());

            if ($changed === []) {
                return $cohort;
            }

            $used = $cohort->seats_reserved + $cohort->seats_taken;

            if ($cohort->seats_total < $used) {
                throw new ConflictHttpException("Capacity cannot be lower than the {$used} seats already in use.");
            }

            if ($cohort->start_date !== null && $cohort->end_date !== null && $cohort->end_date->lt($cohort->start_date)) {
                throw ValidationException::withMessages(['end_date' => ['The end date cannot be before the start date.']]);
            }

            $cohort->save();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'cohort.updated',
                target: $cohort,
                metadata: ['fields' => $changed],
                text: "Updated cohort {$cohort->name}",
            );

            return $cohort;
        });
    }
}
