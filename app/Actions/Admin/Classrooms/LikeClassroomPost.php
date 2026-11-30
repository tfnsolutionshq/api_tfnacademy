<?php

declare(strict_types=1);

namespace App\Actions\Admin\Classrooms;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ClassroomLike;
use App\Models\ClassroomPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class LikeClassroomPost
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, ClassroomPost $post): ClassroomPost
    {
        return DB::transaction(function () use ($actor, $post): ClassroomPost {
            $existing = ClassroomLike::query()
                ->where('classroom_post_id', $post->id)
                ->where('user_id', $actor->id)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->delete();
                $action = 'post_unliked';
                $verb = 'Unliked';
                $liked = false;
            } else {
                ClassroomLike::query()->create([
                    'classroom_post_id' => $post->id,
                    'user_id' => $actor->id,
                ]);
                $action = 'post_liked';
                $verb = 'Liked';
                $liked = true;
            }

            $this->audit->record(
                actor: $actor,
                action: "classroom.{$action}",
                target: $post,
                metadata: ['cohort_id' => $post->cohort_id],
                text: "{$verb} a classroom post",
            );

            $post->refresh()->load(['author', 'attachment'])->loadCount(['replies', 'likes']);
            $post->setAttribute('liked_by_me', $liked);

            return $post;
        });
    }
}
