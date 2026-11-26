<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Blog category changes. The slug is set once, because the public site filters by it.
 */
final class SaveBlogCategory
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(User $actor, array $data, ?BlogCategory $category = null): BlogCategory
    {
        return DB::transaction(function () use ($actor, $data, $category): BlogCategory {
            $creating = $category === null;
            $category ??= new BlogCategory(['sort_order' => 0]);
            $category->fill($data);

            if ($creating) {
                $slug = Str::slug((string) $category->name);

                if ($slug === '' || BlogCategory::withTrashed()->where('slug', $slug)->exists()) {
                    throw ValidationException::withMessages(['name' => ['A category with a similar name already exists.']]);
                }

                $category->slug = $slug;
            }

            $category->save();
            $this->record($actor, $category, $creating ? 'created' : 'updated');

            return $category->refresh()->loadCount('posts');
        });
    }

    public function delete(User $actor, BlogCategory $category): void
    {
        DB::transaction(function () use ($actor, $category): void {
            if (BlogPost::query()->where('category_id', $category->id)->exists()) {
                throw new ConflictHttpException('Move or delete the articles in this category first.');
            }

            $category->delete();
            $this->record($actor, $category, 'deleted');
        });
    }

    private function record(User $actor, BlogCategory $category, string $verb): void
    {
        $this->audit->record(
            actor: $actor,
            action: "blog.category_{$verb}",
            target: $category,
            text: ucfirst($verb)." blog category \"{$category->name}\"",
            kind: AuditKind::Cms,
        );
    }
}
