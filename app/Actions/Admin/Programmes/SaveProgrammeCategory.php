<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Programme category changes. Saved through Eloquent so the public programme cache is cleared.
 */
final class SaveProgrammeCategory
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function save(User $actor, array $data, ?ProgrammeCategory $category = null): ProgrammeCategory
    {
        return DB::transaction(function () use ($actor, $data, $category): ProgrammeCategory {
            $creating = $category === null;
            $category ??= new ProgrammeCategory;

            if ($creating) {
                $data['slug'] = $this->slugFor($data);
                // No order given: go to the end of the list.
                $data['sort_order'] ??= (int) ProgrammeCategory::withTrashed()->max('sort_order') + 1;
            }

            $category->fill($data)->save();
            $this->record($actor, $category, $creating ? 'created' : 'updated');

            return $category->refresh()->loadCount('programmes');
        });
    }

    public function delete(User $actor, ProgrammeCategory $category): void
    {
        DB::transaction(function () use ($actor, $category): void {
            $locked = ProgrammeCategory::query()->lockForUpdate()->findOrFail($category->id);

            // Archived and deleted programmes still point at their category.
            if (Programme::withTrashed()->where('category_id', $locked->id)->exists()) {
                throw new ConflictHttpException('Move or delete the programmes in this category first.');
            }

            $locked->delete();
            $this->record($actor, $locked, 'deleted');
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function slugFor(array $data): string
    {
        $slug = (string) ($data['slug'] ?? Str::slug((string) $data['name']));

        if ($slug === '' || ProgrammeCategory::withTrashed()->where('slug', $slug)->exists()) {
            throw ValidationException::withMessages([
                isset($data['slug']) ? 'slug' : 'name' => ['A category with this slug already exists. Choose a different '.(isset($data['slug']) ? 'slug.' : 'name or provide a slug.')],
            ]);
        }

        return $slug;
    }

    private function record(User $actor, ProgrammeCategory $category, string $verb): void
    {
        $this->audit->record(
            actor: $actor,
            action: "programme.category_{$verb}",
            target: $category,
            text: ucfirst($verb)." programme category \"{$category->name}\"",
            kind: AuditKind::Cohort,
        );
    }
}
