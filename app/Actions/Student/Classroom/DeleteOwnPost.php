<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Actions\Audit\RecordAuditLog;
use App\Models\ClassroomPost;
use App\Models\Enrolment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * A learner deletes their own post or reply. It is a soft removal (the row is kept, flagged with the learner as the
 * remover and no reason), so staff history survives. A removed post takes its replies out of view, and loses any pin.
 * Someone else's post, and anything staff wrote, is refused: students cannot delete or pin others' posts.
 */
final class DeleteOwnPost
{
    public function __construct(
        private readonly ClassroomAccess $access,
        private readonly RecordAuditLog $audit,
    ) {}

    public function handle(User $student, Enrolment $enrolment, ClassroomPost $post, ?string $ip = null, ?string $userAgent = null): void
    {
        $this->access->assertCanWrite($enrolment);

        if ($post->posted_as_admin || $post->author_id !== $student->id) {
            throw new AccessDeniedHttpException('You can only delete your own posts.');
        }

        DB::transaction(function () use ($student, $post, $ip, $userAgent): void {
            $locked = ClassroomPost::query()->lockForUpdate()->find($post->id);

            if (! $locked instanceof ClassroomPost || $locked->removed_at !== null) {
                throw new NotFoundHttpException;
            }

            $locked->update([
                'removed_at' => CarbonImmutable::now('UTC'),
                'removed_by' => $student->id,
                'remove_reason' => null,
                'pinned_at' => null,
                'pinned_by' => null,
            ]);

            $this->audit->handle(
                $student,
                'classroom.student_post_deleted',
                $locked,
                ['cohort_id' => $locked->cohort_id, 'parent_id' => $locked->parent_id],
                $ip,
                $userAgent,
            );
        });
    }
}
