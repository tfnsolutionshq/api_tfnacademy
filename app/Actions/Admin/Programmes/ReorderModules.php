<?php

declare(strict_types=1);

namespace App\Actions\Admin\Programmes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\LevelModule;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReorderModules
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly SnapshotProgramme $snapshot,
    ) {}

    /**
     * @param  list<string>  $moduleIds  every module of the level, in the new order
     */
    public function handle(User $actor, Programme $programme, ProgrammeLevel $level, array $moduleIds): void
    {
        DB::transaction(function () use ($actor, $programme, $level, $moduleIds): void {
            $programme = Programme::query()->whereKey($programme->getKey())->lockForUpdate()->firstOrFail();

            $modules = LevelModule::query()
                ->where('programme_level_id', $level->getKey())
                ->orderBy('sort_order')
                ->get()
                ->keyBy('id');

            $current = $modules->keys()->all();

            if (count($moduleIds) !== count($current) || array_diff($current, $moduleIds) !== []) {
                throw ValidationException::withMessages([
                    'module_ids' => ['List every module of this level exactly once.'],
                ]);
            }

            if ($current === $moduleIds) {
                return;
            }

            if ($programme->published_at !== null) {
                $this->snapshot->ensureCurrent($programme);
            }

            foreach ($moduleIds as $index => $id) {
                $modules[$id]->update(['sort_order' => $index + 1]);
            }

            FlushPublicCatalogueCache::afterCommit();

            $this->audit->record(
                actor: $actor,
                action: 'programme.modules_reordered',
                target: $programme,
                metadata: ['level' => $level->kind->value],
                text: "Reordered modules of {$programme->name}",
            );
        });
    }
}
