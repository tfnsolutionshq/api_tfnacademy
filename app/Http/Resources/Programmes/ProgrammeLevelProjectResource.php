<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\LevelProject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LevelProject
 */
class ProgrammeLevelProjectResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sort_order' => $this->sort_order,
            'label' => $this->label,
            'description' => $this->description,
            'is_capstone' => (bool) $this->is_capstone,
        ];
    }
}
