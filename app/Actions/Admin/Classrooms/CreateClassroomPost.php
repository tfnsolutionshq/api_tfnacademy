<?php

declare(strict_types=1);

namespace App\Actions\Admin\Classrooms;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ClassroomPost;
use App\Models\Cohort;
use App\Models\MediaAsset;
use App\Models\User;
use App\Services\Storage\FileUploadService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * A staff post or reply, labelled as admin. A reply takes its parent's type.
 */
final class CreateClassroomPost
{
    public function __construct(
        private readonly FileUploadService $uploads,
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, Cohort $cohort, array $data, ?UploadedFile $attachment): ClassroomPost
    {
        $media = $attachment !== null
            ? $this->uploads->store($attachment, $actor, ClassroomPost::ATTACHMENT_COLLECTION)
            : null;

        try {
            return DB::transaction(fn (): ClassroomPost => $this->create($actor, $cohort, $data, $media));
        } catch (Throwable $e) {
            if ($media !== null) {
                Storage::disk($media->disk)->delete($media->path);
                $media->forceDelete();
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function create(User $actor, Cohort $cohort, array $data, ?MediaAsset $media): ClassroomPost
    {
        $parent = null;

        if (isset($data['parent_id'])) {
            $parent = ClassroomPost::query()
                ->where('cohort_id', $cohort->id)
                ->whereNull('parent_id')
                ->whereNull('removed_at')
                ->lockForUpdate()
                ->find((string) $data['parent_id']);

            if ($parent === null) {
                throw ValidationException::withMessages(['parent_id' => ['You can only reply to a post in this classroom.']]);
            }
        }

        $post = ClassroomPost::query()->create([
            'cohort_id' => $cohort->id,
            'parent_id' => $parent?->id,
            'author_id' => $actor->id,
            'type' => $parent !== null ? $parent->type : $data['type'],
            'body' => $data['body'],
            'posted_as_admin' => true,
            'attachment_media_asset_id' => $media?->id,
        ]);

        $this->audit->record(
            actor: $actor,
            action: 'classroom.post_created',
            target: $post,
            metadata: ['cohort_id' => $cohort->id, 'type' => $post->type->value, 'parent_id' => $post->parent_id],
            text: ($parent === null ? 'Posted in' : 'Replied in')." the classroom of {$cohort->name}",
        );

        return $post->load(['author', 'attachment'])->loadCount(['replies', 'likes']);
    }
}
