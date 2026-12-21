<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\EnrolmentStatus;
use App\Enums\ItemType;
use App\Enums\SubmissionStatus;
use App\Exceptions\ItemLockedException;
use App\Models\AssignmentSubmission;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Submits (or edits, until it is graded) a learner's work. One submission per learner and assignment.
 *
 *  - Sending the same content again is a no-op (idempotent): same row back, nothing audited.
 *  - Different content while still `submitted` replaces the earlier one.
 *  - Once `graded` it is locked: 409.
 *  - After the due date it is still accepted and flagged late.
 * Contents are never written to the audit log.
 */
final class SubmitAssignment
{
    public function __construct(
        private readonly UnlockRule $unlock,
        private readonly RecordAuditLog $audit,
    ) {}

    /**
     * @return array{submission: AssignmentSubmission, created: bool}
     *
     * @throws ItemLockedException
     */
    public function handle(User $student, Enrolment $enrolment, ModuleItem $item, ?string $notes, ?string $link, ?string $ip = null, ?string $userAgent = null): array
    {
        if ($item->type !== ItemType::Assignment) {
            throw new NotFoundHttpException;
        }

        if ($enrolment->status !== EnrolmentStatus::Active) {
            throw new AccessDeniedHttpException('This course is read-only because your enrolment is no longer active.');
        }

        $state = $this->unlock->state($item->module, $enrolment);

        if ($state['locked']) {
            throw new ItemLockedException($state['opens_at']);
        }

        $notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;
        $link = $link !== null && trim($link) !== '' ? trim($link) : null;

        // A locking read of a row that does not exist yet takes a gap lock in MySQL, and two simultaneous first submissions
        // would deadlock. So: look without a lock; lock only a row that exists; insert otherwise and let the unique key
        // decide a race (the loser edits the winner's row). A real deadlock is retried.
        return DB::transaction(function () use ($student, $enrolment, $item, $notes, $link, $ip, $userAgent): array {
            if ($this->exists($enrolment, $item)) {
                return ['submission' => $this->edit($student, $this->locked($enrolment, $item), $item, $notes, $link, $ip, $userAgent), 'created' => false];
            }

            try {
                $submission = AssignmentSubmission::query()->create([
                    'enrolment_id' => $enrolment->id,
                    'module_item_id' => $item->id,
                    'notes' => $notes,
                    'link' => $link,
                    'status' => SubmissionStatus::Submitted,
                    'is_late' => $this->isLate($item),
                    'submitted_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return ['submission' => $this->edit($student, $this->locked($enrolment, $item), $item, $notes, $link, $ip, $userAgent), 'created' => false];
            }

            $this->audit->handle($student, 'learn.assignment_submitted', $submission, ['item_id' => $item->id, 'late' => $submission->is_late], $ip, $userAgent);

            return ['submission' => $submission, 'created' => true];
        }, 3);
    }

    private function exists(Enrolment $enrolment, ModuleItem $item): bool
    {
        return AssignmentSubmission::query()
            ->where('enrolment_id', $enrolment->id)
            ->where('module_item_id', $item->id)
            ->exists();
    }

    private function locked(Enrolment $enrolment, ModuleItem $item): AssignmentSubmission
    {
        return AssignmentSubmission::query()
            ->where('enrolment_id', $enrolment->id)
            ->where('module_item_id', $item->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function edit(User $student, AssignmentSubmission $existing, ModuleItem $item, ?string $notes, ?string $link, ?string $ip, ?string $userAgent): AssignmentSubmission
    {
        if ($existing->status === SubmissionStatus::Graded) {
            throw new ConflictHttpException('This assignment has been graded and can no longer be changed.');
        }

        if ($existing->notes === $notes && $existing->link === $link) {
            return $existing;
        }

        $existing->update([
            'notes' => $notes,
            'link' => $link,
            'is_late' => $this->isLate($item),
            'submitted_at' => now(),
        ]);

        $this->audit->handle($student, 'learn.assignment_edited', $existing, ['item_id' => $item->id, 'late' => $existing->is_late], $ip, $userAgent);

        return $existing;
    }

    private function isLate(ModuleItem $item): bool
    {
        return $item->due_at !== null && now()->greaterThan($item->due_at);
    }
}
