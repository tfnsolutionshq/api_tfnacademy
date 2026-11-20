<?php

declare(strict_types=1);

namespace App\Http\Resources\Consultations;

use App\Models\ConsultationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ConsultationRequest
 */
class ConsultationRequestResource extends JsonResource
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
            'need' => $this->need,
            'engagement_type' => $this->engagement_type,
            'budget_range' => $this->budget_range,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
