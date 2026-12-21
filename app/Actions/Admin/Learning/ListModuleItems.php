<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Support\ListQuery\Filter;
use App\Support\ListQuery\ListDefinition;
use Illuminate\Database\Eloquent\Builder;

final class ListModuleItems
{
    /**
     * @return Builder<ModuleItem>
     */
    public function query(LevelModule $module): Builder
    {
        return ModuleItem::query()->where('level_module_id', $module->getKey());
    }

    public function definition(): ListDefinition
    {
        return new ListDefinition(
            search: ['title'],
            filters: [
                'type' => Filter::in('type'),
                'is_published' => Filter::boolean('is_published'),
            ],
            sorts: ['sort_order' => 'sort_order', 'title' => 'title', 'created_at' => 'created_at'],
            defaultSort: 'sort_order',
        );
    }
}
