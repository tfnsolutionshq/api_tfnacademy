<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\LevelModule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LevelModule
 */
class ProgrammeLevelModuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sort_order' => $this->sort_order,
            'name' => $this->name,
            'description' => $this->description,
            'is_capstone' => (bool) $this->is_capstone,
            'is_certification_prep' => (bool) $this->is_certification_prep,
        ];
    }
}
