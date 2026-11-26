<?php

declare(strict_types=1);

namespace App\Actions\Admin\Classrooms;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ClassroomPost;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Pin, unpin and remove. Every change is audited; repeating one does nothing.
 */
final class ModerateClassroomPost
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function pin(User $actor, ClassroomPost $post, bool $pinned): ClassroomPost
    {
        return DB::transaction(function () use ($actor, $post, $pinned): ClassroomPost {
            $post = $this->lock($post);

            if ($pinned && ($post->removed_at !== null || $post->parent_id !== null)) {
                throw new ConflictHttpException('Only a visible top-level post can be pinned.');
            }

            if (($post->pinned_at !== null) !== $pinned) {
                $post->update([
                    'pinned_at' => $pinned ? CarbonImmutable::now('UTC') : null,
                    'pinned_by' => $pinned ? $actor->id : null,
                ]);

                $this->record($actor, $post, $pinned ? 'post_pinned' : 'post_unpinned', $pinned ? 'Pinned' : 'Unpinned');
            }

            return $this->fresh($post);
        });
    }

    public function remove(User $actor, ClassroomPost $post, ?string $reason): ClassroomPost
    {
        return DB::transaction(function () use ($actor, $post, $reason): ClassroomPost {
            $post = $this->lock($post);

            if ($post->removed_at === null) {
                $post->update([
                    'removed_at' => CarbonImmutable::now('UTC'),
                    'removed_by' => $actor->id,
                    'remove_reason' => $reason,
                    'pinned_at' => null,
                    'pinned_by' => null,
                ]);

                $this->record($actor, $post, 'post_removed', 'Removed', ['reason' => $reason]);
            }

            return $this->fresh($post);
        });
    }

    private function lock(ClassroomPost $post): ClassroomPost
    {
        return ClassroomPost::query()->lockForUpdate()->findOrFail($post->id);
    }

    private function fresh(ClassroomPost $post): ClassroomPost
    {
        return $post->refresh()->load(['author', 'attachment'])->loadCount(['replies', 'likes']);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(User $actor, ClassroomPost $post, string $action, string $verb, array $metadata = []): void
    {
        $this->audit->record(
            actor: $actor,
            action: "classroom.{$action}",
            target: $post,
            metadata: ['cohort_id' => $post->cohort_id, 'author_id' => $post->author_id, ...$metadata],
            text: "{$verb} a classroom post",
        );
    }
}
