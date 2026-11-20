<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\Cohort;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public cohort summary. Deliberately omits private links (e.g. whatsapp_link).
 *
 * @mixin Cohort
 */
class PublicCohortResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'seats_available' => $this->seats_available,
            'status' => $this->status->value,
        ];
    }
}
