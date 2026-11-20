<?php

declare(strict_types=1);

namespace App\Http\Resources\Hub;

use App\Models\HubPlanConfig;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin HubPlanConfig
 */
class HubPlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code->value,
            'label' => $this->label,
            'unit' => $this->unit,
            'description' => $this->description,
            'max_units' => $this->max_units,
        ];
    }
}
