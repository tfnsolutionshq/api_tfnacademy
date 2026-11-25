<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use Illuminate\Http\Request;

/**
 * @mixin Programme
 */
class ProgrammeResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $category = $this->category;
        $override = $this->price_override_kobo !== null
            ? $this->money('price_override', $this->price_override_kobo)
            : ['price_override_kobo' => null, 'price_override' => null];

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'icon' => $this->icon,
            'category' => $category !== null
                ? ['id' => $category->id, 'slug' => $category->slug, 'name' => $category->name]
                : null,
            'tagline' => $this->tagline,
            'tags' => $this->tags ?? [],
            'tools_text' => $this->tools_text,
            'need_to_know' => $this->need_to_know,
            'able_to_do' => $this->able_to_do,
            'real_world_problem' => $this->real_world_problem,
            'proof_project' => $this->proof_project,
            'career_translation' => $this->career_translation,
            'status' => $this->status->value,
            'version' => $this->version,
            'is_kids' => $this->is_kids,
            'sort_order' => $this->sort_order,
            'website' => [
                'show_price' => $this->show_price,
                ...$override,
                'is_featured' => (bool) $this->is_featured,
                'syllabus_file_id' => $this->syllabus_media_asset_id,
            ],
            'cohorts_count' => $this->whenCounted('cohorts'),
            'certifications' => $this->whenLoaded('certifications', fn () => $this->certifications->pluck('name')->all()),
            'levels' => $this->whenLoaded('levels', fn () => $this->levels->map(static fn (ProgrammeLevel $level): array => [
                'id' => $level->id,
                'kind' => $level->kind->value,
                'prerequisites' => $level->prerequisites,
                'expectations' => $level->expectations,
                'modules' => $level->modules->map(static fn (LevelModule $module): array => $module->only(
                    ['id', 'name', 'description', 'is_capstone', 'is_certification_prep', 'sort_order'],
                ))->all(),
                'projects' => $level->projects->map(static fn (LevelProject $project): array => $project->only(
                    ['id', 'label', 'description', 'is_capstone', 'sort_order'],
                ))->all(),
            ])->all()),
            'published_at' => $this->iso($this->published_at),
            'created_at' => $this->iso($this->created_at),
            'updated_at' => $this->iso($this->updated_at),
        ];
    }
}
