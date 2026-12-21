<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\LevelModule;
use App\Models\LevelProject;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Replaces a programme's curriculum with the given levels. Array order is display order.
 * Rows carrying an `id` are updated, others created, and omitted rows deleted (through Eloquent).
 */
final class SyncCurriculum
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $levels
     */
    public function handle(User $actor, Programme $programme, array $levels): Programme
    {
        return DB::transaction(function () use ($actor, $programme, $levels): Programme {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            if ($programme->published_at !== null) {
                $this->snapshot->ensureCurrent($programme);
            }

            $existing = ProgrammeLevel::query()->where('programme_id', $programme->getKey())->get()
                ->keyBy(static fn (ProgrammeLevel $level): string => $level->kind->value);

            foreach ($levels as $index => $input) {
                $level = $existing->pull((string) $input['kind'])
                    ?? new ProgrammeLevel(['programme_id' => $programme->getKey(), 'kind' => $input['kind']]);

                $level->fill([
                    'sort_order' => $index + 1,
                    'prerequisites' => (string) ($input['prerequisites'] ?? $level->prerequisites),
                    'expectations' => (string) ($input['expectations'] ?? $level->expectations),
                ])->save();

                $this->syncRows($level->modules(), (array) $input['modules'], "levels.{$index}.modules", ['is_capstone', 'is_certification_prep']);

                if (array_key_exists('projects', $input)) {
                    $this->syncRows($level->projects(), (array) $input['projects'], "levels.{$index}.projects", ['is_capstone']);
                }
            }

            $this->assertNoLearningContent($existing->flatMap(static fn (ProgrammeLevel $level) => $level->modules)->all());
            $existing->each->delete();

            $programme->touch();
            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'programme.curriculum_updated',
                target: $programme,
                metadata: ['levels' => array_column($levels, 'kind')],
                text: "Updated the curriculum of {$programme->name}",
            );

            return $programme;
        });
    }

    /**
     * @param  HasMany<LevelModule, ProgrammeLevel>|HasMany<LevelProject, ProgrammeLevel>  $relation
     * @param  array<int, array<string, mixed>>  $rows
     * @param  list<string>  $flags
     */
    private function syncRows(HasMany $relation, array $rows, string $path, array $flags): void
    {
        $existing = $relation->get()->keyBy(static fn (Model $row): string => (string) $row->getKey());

        foreach (array_values($rows) as $index => $input) {
            if (isset($input['id'])) {
                $row = $existing->pull((string) $input['id']);

                if ($row === null) {
                    throw ValidationException::withMessages([
                        "{$path}.{$index}.id" => ['This item does not belong to this level.'],
                    ]);
                }
            } else {
                $row = $relation->make();
            }

            $attributes = ['sort_order' => $index + 1];

            foreach (['name', 'label'] as $title) {
                if (isset($input[$title])) {
                    $attributes[$title] = $input[$title];
                }
            }

            $attributes['description'] = (string) ($input['description'] ?? $row->getAttribute('description'));

            foreach ($flags as $flag) {
                $attributes[$flag] = (bool) ($input[$flag] ?? $row->getAttribute($flag));
            }

            $row->fill($attributes)->save();
        }

        $this->assertNoLearningContent($existing->all());
        $existing->each->delete();
    }

    /**
     * A module that holds learning content (and so student progress and submissions) is never deleted by a sync.
     *
     * @param  array<int|string, Model>  $doomed
     */
    private function assertNoLearningContent(array $doomed): void
    {
        $moduleIds = collect($doomed)->filter(static fn (Model $row): bool => $row instanceof LevelModule)->map(static fn (Model $row) => $row->getKey());

        if ($moduleIds->isNotEmpty() && ModuleItem::query()->whereIn('level_module_id', $moduleIds->all())->exists()) {
            throw new ConflictHttpException('A module that has learning content cannot be removed. Remove or move its content first.');
        }
    }
}
