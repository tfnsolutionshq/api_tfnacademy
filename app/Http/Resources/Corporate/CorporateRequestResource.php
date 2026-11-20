<?php

declare(strict_types=1);

namespace App\Http\Resources\Corporate;

use App\Models\CorporateRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CorporateRequest
 */
class CorporateRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status->value,
            'organisation' => $this->organisation,
            'training_areas' => $this->training_areas,
            'delivery_preference' => $this->delivery_preference->value,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
