<?php

declare(strict_types=1);

namespace App\Http\Resources\Careers;

use App\Models\CareerApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CareerApplication
 */
class CareerApplicationResource extends JsonResource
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
            'role_code' => $this->role_code,
            'has_cv' => $this->cv_path !== null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
