<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\ProgrammeVersion;

/**
 * Stores the content of a programme under its current version number.
 */
final class SnapshotProgramme
{
    /**
     * Returns the snapshot for the programme's current version, creating it if missing. Never overwrites one.
     */
    public function ensureCurrent(Programme $programme, ?string $publishedBy = null): ProgrammeVersion
    {
        $version = (int) ($programme->version ?? 1);

        $existing = ProgrammeVersion::query()
            ->where('programme_id', $programme->getKey())
            ->where('version', $version)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return ProgrammeVersion::query()->create([
            'programme_id' => $programme->getKey(),
            'version' => $version,
            'snapshot' => $this->capture((string) $programme->getKey()),
            'published_by' => $publishedBy,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function capture(string $programmeId): array
    {
        $programme = Programme::query()
            ->withTrashed()
            ->with(['category', 'certifications', 'levels.modules', 'levels.projects'])
            ->findOrFail($programmeId);

        $content = $programme->only([
            'slug', 'name', 'short_name', 'icon', 'tagline', 'tags', 'tools_text', 'need_to_know',
            'able_to_do', 'real_world_problem', 'proof_project', 'career_translation',
        ]);

        $content['category'] = $programme->category?->slug;
        $content['certifications'] = $programme->certifications->pluck('name')->all();
        $content['levels'] = $programme->levels->map(static fn (ProgrammeLevel $level): array => [
            'kind' => $level->kind->value,
            'prerequisites' => $level->prerequisites,
            'expectations' => $level->expectations,
            'modules' => $level->modules->map(static fn (LevelModule $module): array => $module->only(
                ['name', 'description', 'is_capstone', 'is_certification_prep'],
            ))->all(),
            'projects' => $level->projects->map(static fn (LevelProject $project): array => $project->only(
                ['label', 'description', 'is_capstone'],
            ))->all(),
        ])->all();

        return $content;
    }
}
