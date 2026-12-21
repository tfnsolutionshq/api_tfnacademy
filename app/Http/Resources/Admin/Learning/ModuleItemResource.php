<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Learning;

use App\Http\Resources\Admin\AdminResource;
use App\Models\ModuleItem;
use Illuminate\Http\Request;

/**
 * @mixin ModuleItem
 */
class ModuleItemResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'module_id' => $this->level_module_id,
            'type' => $this->type->value,
            'title' => $this->title,
            'sort_order' => $this->sort_order,
            'duration_minutes' => $this->duration_minutes,
            'is_published' => $this->is_published,
            'media_asset_id' => $this->media_asset_id,
            'external_url' => $this->external_url,
            'instructions' => $this->instructions,
            'due_at' => $this->iso($this->due_at),
            'max_score' => $this->max_score,
            'class_session_id' => $this->class_session_id,
            'time_limit_minutes' => $this->time_limit_minutes,
            'pass_percent' => $this->pass_percent,
            'max_attempts' => $this->max_attempts,
            'allow_review' => $this->allow_review,
        ];
    }
}
