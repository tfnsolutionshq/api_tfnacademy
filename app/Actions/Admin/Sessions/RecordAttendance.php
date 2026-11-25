<?php

declare(strict_types=1);

namespace App\Actions\Admin\Sessions;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\EnrolmentStatus;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\SessionAttendance;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class RecordAttendance
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  list<array{enrolment_id: string, present: bool|int|string}>  $rows
     */
    public function handle(User $actor, ClassSession $session, array $rows): void
    {
        DB::transaction(function () use ($actor, $session, $rows): void {
            if ($session->starts_at->isFuture()) {
                throw new ConflictHttpException('Attendance can only be recorded once the session has started.');
            }

            $members = Enrolment::query()
                ->where('cohort_id', $session->cohort_id)
                ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
                ->pluck('id')
                ->flip();

            $changed = 0;

            foreach ($rows as $index => $row) {
                if (! $members->has($row['enrolment_id'])) {
                    throw ValidationException::withMessages([
                        "attendance.{$index}.enrolment_id" => ['This learner is not an active member of the cohort.'],
                    ]);
                }

                $record = SessionAttendance::query()->firstOrNew([
                    'class_session_id' => $session->getKey(),
                    'enrolment_id' => $row['enrolment_id'],
                ]);
                $record->present = filter_var($row['present'], FILTER_VALIDATE_BOOLEAN);

                if (! $record->exists || $record->isDirty()) {
                    $record->save();
                    $changed++;
                }
            }

            if ($changed === 0) {
                return;
            }

            $this->audit->record(
                actor: $actor,
                action: 'session.attendance_recorded',
                target: $session,
                metadata: ['changed' => $changed],
                text: "Recorded attendance for {$session->title}",
            );
        });
    }
}
