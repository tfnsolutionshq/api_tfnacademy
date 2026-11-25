<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Programmes\FlushPublicCatalogueCache;
use App\Actions\Admin\Programmes\SnapshotProgramme;
use App\Enums\CohortStatus;
use App\Enums\ProgrammeStatus;
use App\Models\Cohort;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Cohort lifecycle: Draft <-> Open (enrolment), then Running, then Completed. Repeating a step is a no-op.
 */
final class TransitionCohort
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    public function open(User $actor, Cohort $cohort): Cohort
    {
        return $this->apply($actor, $cohort, 'opened', function (Cohort $locked): ?CohortStatus {
            if ($locked->status === CohortStatus::Open) {
                return null;
            }

            $this->assertFrom($locked, [CohortStatus::Draft, CohortStatus::Closed], 'opened');

            if ($locked->programme()->firstOrFail()->status !== ProgrammeStatus::Published) {
                throw new ConflictHttpException('Publish the programme before opening enrolment.');
            }

            return CohortStatus::Open;
        });
    }

    public function close(User $actor, Cohort $cohort): Cohort
    {
        return $this->apply($actor, $cohort, 'closed', function (Cohort $locked): ?CohortStatus {
            if (in_array($locked->status, [CohortStatus::Draft, CohortStatus::Closed], true)) {
                return null;
            }

            $this->assertFrom($locked, [CohortStatus::Open], 'closed');

            return CohortStatus::Draft;
        });
    }

    public function start(User $actor, Cohort $cohort): Cohort
    {
        return $this->apply($actor, $cohort, 'started', function (Cohort $locked): ?CohortStatus {
            if ($locked->status === CohortStatus::Running) {
                return null;
            }

            $this->assertFrom($locked, [CohortStatus::Draft, CohortStatus::Open, CohortStatus::Closed], 'started');

            // Pin the cohort to the programme version it starts on.
            $programme = Programme::query()->findOrFail($locked->programme_id);
            $latest = $programme->versions()->max('version');
            $locked->programme_version = $latest !== null
                ? (int) $latest
                : $this->snapshot->ensureCurrent($programme)->version;

            return CohortStatus::Running;
        });
    }

    public function complete(User $actor, Cohort $cohort): Cohort
    {
        return $this->apply($actor, $cohort, 'completed', function (Cohort $locked): ?CohortStatus {
            if ($locked->status === CohortStatus::Completed) {
                return null;
            }

            $this->assertFrom($locked, [CohortStatus::Running], 'completed');

            return CohortStatus::Completed;
        });
    }

    /**
     * @param  \Closure(Cohort): ?CohortStatus  $next  returns null when there is nothing to do
     */
    private function apply(User $actor, Cohort $cohort, string $verb, \Closure $next): Cohort
    {
        return DB::transaction(function () use ($actor, $cohort, $verb, $next): Cohort {
            $locked = Cohort::query()->whereKey($cohort->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $to = $next($locked);

            if ($to === null) {
                return $locked;
            }

            $locked->status = $to;
            $locked->save();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: "cohort.{$verb}",
                target: $locked,
                metadata: ['from' => $from->value, 'to' => $to->value, 'programme_version' => $locked->programme_version],
                text: ucfirst($verb)." cohort {$locked->name}",
            );

            return $locked;
        });
    }

    /**
     * @param  list<CohortStatus>  $allowed
     */
    private function assertFrom(Cohort $cohort, array $allowed, string $verb): void
    {
        if (! in_array($cohort->status, $allowed, true)) {
            throw new ConflictHttpException("A {$cohort->status->value} cohort cannot be {$verb}.");
        }
    }
}
