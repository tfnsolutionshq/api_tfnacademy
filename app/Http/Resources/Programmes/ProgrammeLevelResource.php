<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\ProgrammeLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProgrammeLevel
 */
class ProgrammeLevelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'sort_order' => $this->sort_order,
            'prerequisites' => $this->prerequisites,
            'expectations' => $this->expectations,
            'modules' => ProgrammeLevelModuleResource::collection($this->whenLoaded('modules')),
            'projects' => ProgrammeLevelProjectResource::collection($this->whenLoaded('projects')),
        ];
    }
}
