<?php

declare(strict_types=1);

namespace App\Http\Resources\Kids;

use App\Models\KidsProgramme;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{age_groups: list<string>, programmes: Collection<int, KidsProgramme>} $resource
 */
class KidsContentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'age_groups' => $this->resource['age_groups'],
            'programmes' => KidsProgrammeResource::collection($this->resource['programmes'])->resolve($request),
        ];
    }
}
