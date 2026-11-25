<?php

declare(strict_types=1);

namespace App\Actions\Admin\Cohorts;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Programmes\FlushPublicCatalogueCache;
use App\Enums\AuditKind;
use App\Enums\CohortStatus;
use App\Enums\EnrolmentStatus;
use App\Enums\SeatReservationStatus;
use App\Models\Application;
use App\Models\Cohort;
use App\Models\Enrolment;
use App\Models\SeatReservation;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Moves a learner's seat to another open cohort of the same programme. Seat counters, the reservation,
 * the application and the enrolment change together. Repeating a completed move does nothing.
 * The amount already quoted or paid is not recalculated.
 */
final class MoveEnrolment
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, Cohort $source, Enrolment $enrolment, string $targetId): Enrolment
    {
        return DB::transaction(function () use ($actor, $source, $enrolment, $targetId): Enrolment {
            // Lock in a stable order so two opposite moves cannot deadlock.
            $cohorts = Cohort::query()
                ->whereIn('id', [$source->getKey(), $targetId])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $enrolment = Enrolment::query()->whereKey($enrolment->getKey())->lockForUpdate()->firstOrFail();
            $from = $cohorts->get($source->getKey());
            $to = $cohorts->get($targetId);

            if ($from === null || $to === null) {
                throw (new ModelNotFoundException)->setModel(Cohort::class);
            }

            if ($enrolment->cohort_id === $to->id) {
                return $enrolment;
            }

            if ($enrolment->cohort_id !== $from->id) {
                throw (new ModelNotFoundException)->setModel(Enrolment::class);
            }

            if (in_array($enrolment->status, [EnrolmentStatus::Completed, EnrolmentStatus::Withdrawn], true)) {
                throw new ConflictHttpException("A {$enrolment->status->value} enrolment cannot be moved.");
            }

            if ($to->programme_id !== $from->programme_id) {
                throw new ConflictHttpException('Learners can only move between cohorts of the same programme.');
            }

            if ($to->status !== CohortStatus::Open) {
                throw new ConflictHttpException('The destination cohort is not open for enrolment.');
            }

            $reservations = SeatReservation::query()
                ->where('application_id', $enrolment->application_id)
                ->where('cohort_id', $from->id)
                ->whereIn('status', [SeatReservationStatus::Held->value, SeatReservationStatus::Converted->value])
                ->lockForUpdate()
                ->get();

            if ($reservations->isEmpty()) {
                throw new ConflictHttpException('This learner holds no seat in this cohort.');
            }

            if ($to->seats_available < $reservations->count()) {
                throw new ConflictHttpException('The destination cohort is full.');
            }

            foreach ($reservations as $reservation) {
                $counter = $reservation->status === SeatReservationStatus::Held ? 'seats_reserved' : 'seats_taken';
                $from->{$counter} = max(0, $from->{$counter} - 1);
                $to->{$counter} += 1;
            }

            $from->save();
            $to->save();

            Application::query()->findOrFail($enrolment->application_id)->update(['cohort_id' => $to->id]);

            foreach ($reservations as $reservation) {
                $reservation->update(['cohort_id' => $to->id]);
            }

            $enrolment->refresh()->update(['cohort_id' => $to->id]);
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'enrolment.moved',
                target: $enrolment,
                metadata: ['from_cohort_id' => $from->id, 'to_cohort_id' => $to->id],
                text: "Moved a learner from {$from->name} to {$to->name}",
                kind: AuditKind::Cohort,
            );

            return $enrolment;
        });
    }
}
