<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\LevelModule;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Publishes or hides a module for learners and sets the week it opens. Goes live at once, through Eloquent.
 */
final class UpdateModuleSettings
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array{is_published?: bool, unlock_week?: int|null}  $changes
     */
    public function handle(User $actor, LevelModule $module, array $changes): LevelModule
    {
        return DB::transaction(function () use ($actor, $module, $changes): LevelModule {
            $locked = LevelModule::query()->whereKey($module->getKey())->lockForUpdate()->firstOrFail();
            $locked->fill($changes);

            if (! $locked->isDirty()) {
                return $locked;
            }

            $changed = array_keys($locked->getDirty());
            $locked->save();

            $this->audit->record(
                actor: $actor,
                action: 'programme.module_updated',
                target: $locked,
                metadata: ['fields' => $changed, 'is_published' => $locked->is_published, 'unlock_week' => $locked->unlock_week],
                text: ($locked->is_published ? 'Updated' : 'Updated (hidden)')." the learning module {$locked->name}",
            );

            return $locked;
        });
    }
}
