<?php

declare(strict_types=1);

namespace App\Actions\Student\Classroom;

use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\Enrolment;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Likes or unlikes a post. Both directions are idempotent: a learner has at most one like per post (a unique key settles
 * a race), liking twice changes nothing, and unliking a post that is not liked changes nothing. Likes are not audited.
 */
final class SetPostLike
{
    public function __construct(private readonly ClassroomAccess $access) {}

    /**
     * @return array{liked: bool, likes_count: int}
     */
    public function handle(User $student, Enrolment $enrolment, ClassroomPost $post, bool $liked): array
    {
        $this->access->assertCanWrite($enrolment);

        if ($liked) {
            // Insert and let the unique key decide a race: no locking read of a row that may not exist (gap-lock deadlocks).
            try {
                ClassroomLike::query()->firstOrCreate(['classroom_post_id' => $post->id, 'user_id' => $student->id]);
            } catch (UniqueConstraintViolationException) {
                // The same learner liked it a moment ago, from another request.
            }
        } else {
            ClassroomLike::query()->where('classroom_post_id', $post->id)->where('user_id', $student->id)->delete();
        }

        return [
            'liked' => $liked,
            'likes_count' => ClassroomLike::query()->where('classroom_post_id', $post->id)->count(),
        ];
    }
}
