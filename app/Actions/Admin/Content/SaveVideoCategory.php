<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\User;
use App\Models\Video;
use App\Models\VideoCategory;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Video category changes. Renaming a category renames it on its videos too.
 */
final class SaveVideoCategory
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly ListVideoCategories $categories,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(User $actor, array $data, ?VideoCategory $category = null): VideoCategory
    {
        return DB::transaction(function () use ($actor, $data, $category): VideoCategory {
            $creating = $category === null;
            $category = $creating ? new VideoCategory : VideoCategory::query()->lockForUpdate()->findOrFail($category->id);
            $previous = $creating ? null : $category->name;

            $category->fill($data)->save();

            if ($previous !== null && $previous !== $category->name) {
                // Saved one by one so the media observer runs for each video.
                Video::withTrashed()->where('category', $previous)->get()
                    ->each(static fn (Video $video) => $video->fill(['category' => $category->name])->save());
            }

            $this->record($actor, $category, $creating ? 'created' : 'updated', $previous);

            return $this->categories->query()->findOrFail($category->id);
        });
    }

    public function delete(User $actor, VideoCategory $category): void
    {
        DB::transaction(function () use ($actor, $category): void {
            if (Video::query()->where('category', $category->name)->exists()) {
                throw new ConflictHttpException('Move or delete the videos in this category first.');
            }

            $category->delete();
            $this->record($actor, $category, 'deleted');
        });
    }

    private function record(User $actor, VideoCategory $category, string $verb, ?string $previous = null): void
    {
        $this->audit->record(
            actor: $actor,
            action: "video.category_{$verb}",
            target: $category,
            metadata: $previous !== null && $previous !== $category->name ? ['from' => $previous, 'to' => $category->name] : [],
            text: ucfirst($verb)." video category \"{$category->name}\"",
            kind: AuditKind::Cms,
        );
    }
}
