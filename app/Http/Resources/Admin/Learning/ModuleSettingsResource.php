<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Learning;

use App\Http\Resources\Admin\AdminResource;
use App\Models\LevelModule;
use Illuminate\Http\Request;

/**
 * @mixin LevelModule
 */
class ModuleSettingsResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'is_published' => $this->is_published,
            'unlock_week' => $this->unlock_week,
        ];
    }
}
