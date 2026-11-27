<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\Certification;
use App\Models\Programme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Certification
 */
class CertificationListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'programmes' => $this->programmes->map(static fn (Programme $programme): array => [
                'name' => $programme->name,
                'slug' => $programme->slug,
            ])->values()->all(),
        ];
    }
}
