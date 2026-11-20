<?php

declare(strict_types=1);

namespace App\Http\Resources\Kids;

use App\Models\KidsRegistration;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KidsRegistration
 */
class KidsRegistrationResource extends JsonResource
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
            'age_group' => $this->age_group,
            'programme' => $this->whenLoaded('programme', fn (): array => [
                'id' => $this->programme->id,
                'slug' => $this->programme->slug,
                'name' => $this->programme->name,
            ]),
            'consent_version' => $this->consent_version,
            'consented_at' => $this->consent_at->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
