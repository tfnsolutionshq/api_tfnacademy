<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\EnrolmentStatus;
use App\Models\ClassroomPost;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Who may see and write in which classroom. A classroom is a cohort: it can be read with an `active` or `completed`
 * enrolment in that cohort, and written to only with an `active` one. A post in any other cohort, a removed post, or a
 * reply under a removed post is the same 404 as one that never existed.
 */
final class ClassroomAccess
{
    public function __construct(private readonly OwnRecords $own) {}

    /**
     * The caller's readable enrolments, keyed by cohort id (an active one wins over a completed one).
     *
     * @return Collection<string, Enrolment>
     */
    public function enrolments(User $student): Collection
    {
        return $this->own->enrolments($student)
            ->whereNotNull('cohort_id')
            ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->orderByDesc('status') // keyBy keeps the last row per cohort: 'active' sorts after 'completed'
            ->get()
            ->keyBy('cohort_id');
    }

    /**
     * A visible post of one of the caller's classrooms, with the enrolment that gives access to it.
     *
     * @return array{post: ClassroomPost, enrolment: Enrolment}
     */
    public function post(User $student, string $postId): array
    {
        $enrolments = $this->enrolments($student);

        $post = ClassroomPost::query()
            ->whereKey($postId)
            ->whereIn('cohort_id', $enrolments->keys())
            ->whereNull('removed_at')
            ->first();

        if (! $post instanceof ClassroomPost || ($post->parent_id !== null && ! $this->parentVisible($post))) {
            throw new NotFoundHttpException;
        }

        return ['post' => $post, 'enrolment' => $enrolments->get($post->cohort_id) ?? throw new NotFoundHttpException];
    }

    /**
     * @throws AccessDeniedHttpException
     */
    public function assertCanWrite(Enrolment $enrolment): void
    {
        if ($enrolment->status !== EnrolmentStatus::Active) {
            throw new AccessDeniedHttpException('This classroom is read-only because your enrolment is no longer active.');
        }
    }

    private function parentVisible(ClassroomPost $reply): bool
    {
        return ClassroomPost::query()
            ->whereKey($reply->parent_id)
            ->where('cohort_id', $reply->cohort_id)
            ->whereNull('removed_at')
            ->exists();
    }
}
