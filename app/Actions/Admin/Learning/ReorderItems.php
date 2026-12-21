<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ReorderItems
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  list<string>  $itemIds  every item of the module, in the new order
     */
    public function handle(User $actor, LevelModule $module, array $itemIds): void
    {
        DB::transaction(function () use ($actor, $module, $itemIds): void {
            $items = ModuleItem::query()->where('level_module_id', $module->getKey())->lockForUpdate()->get()->keyBy('id');

            if (count($itemIds) !== $items->count() || array_diff($items->keys()->all(), $itemIds) !== []) {
                throw ValidationException::withMessages(['item_ids' => ['List every item of this module exactly once.']]);
            }

            foreach ($itemIds as $index => $id) {
                $item = $items->get($id);

                if ($item instanceof ModuleItem && $item->sort_order !== $index + 1) {
                    $item->update(['sort_order' => $index + 1]);
                }
            }

            $this->audit->record($actor, 'programme.items_reordered', $module, ['count' => count($itemIds)], "Reordered the content of {$module->name}");
        });
    }
}
