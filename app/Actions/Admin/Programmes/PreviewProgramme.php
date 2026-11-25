<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Models\Certification;
use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\Programme;
use App\Models\ProgrammeCategory;
use App\Models\ProgrammeLevel;
use Illuminate\Database\Eloquent\Collection;

/**
 * Builds the programme as it would look with unsaved edits applied. Nothing is written.
 */
final class PreviewProgramme
{
    /**
     * @param  array<string, mixed>  $edits
     */
    public function handle(Programme $programme, array $edits): Programme
    {
        $preview = Programme::query()
            ->with(['category', 'certifications', 'levels.modules', 'levels.projects', 'openCohorts'])
            ->findOrFail($programme->getKey());

        $preview->fill(array_diff_key($edits, array_flip(['certifications', 'levels'])));

        if (isset($edits['category_id'])) {
            $preview->setRelation('category', ProgrammeCategory::query()->find($edits['category_id']));
        }

        if (array_key_exists('certifications', $edits)) {
            $preview->setRelation('certifications', new Collection(array_map(
                static fn (string $name): Certification => Certification::query()->where('name', $name)->first()
                    ?? new Certification(['name' => $name]),
                array_values((array) $edits['certifications']),
            )));
        }

        if (array_key_exists('levels', $edits)) {
            $preview->setRelation('levels', $this->levels($preview, array_values((array) $edits['levels'])));
        }

        return $preview;
    }

    /**
     * @param  list<array<string, mixed>>  $inputs
     * @return Collection<int, ProgrammeLevel>
     */
    private function levels(Programme $preview, array $inputs): Collection
    {
        $existing = $preview->levels->keyBy(static fn (ProgrammeLevel $level): string => $level->kind->value);
        $levels = [];

        foreach ($inputs as $index => $input) {
            $current = $existing->get((string) $input['kind']);

            $level = new ProgrammeLevel([
                'kind' => $input['kind'],
                'sort_order' => $index + 1,
                'prerequisites' => (string) ($input['prerequisites'] ?? $current?->prerequisites),
                'expectations' => (string) ($input['expectations'] ?? $current?->expectations),
            ]);
            $level->id = $current?->id;

            $modules = [];

            foreach (array_values((array) $input['modules']) as $position => $row) {
                $modules[] = new LevelModule([
                    'sort_order' => $position + 1,
                    'name' => $row['name'],
                    'description' => (string) ($row['description'] ?? ''),
                    'is_capstone' => (bool) ($row['is_capstone'] ?? false),
                    'is_certification_prep' => (bool) ($row['is_certification_prep'] ?? false),
                ]);
            }

            if (array_key_exists('projects', $input)) {
                $projects = [];

                foreach (array_values((array) $input['projects']) as $position => $row) {
                    $projects[] = new LevelProject([
                        'sort_order' => $position + 1,
                        'label' => $row['label'],
                        'description' => (string) ($row['description'] ?? ''),
                        'is_capstone' => (bool) ($row['is_capstone'] ?? false),
                    ]);
                }

                $level->setRelation('projects', new Collection($projects));
            } else {
                $level->setRelation('projects', $current !== null ? $current->projects : new Collection);
            }

            $level->setRelation('modules', new Collection($modules));
            $levels[] = $level;
        }

        return new Collection($levels);
    }
}
