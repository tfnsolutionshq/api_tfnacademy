<?php

declare(strict_types=1);

namespace App\Http\Resources\Kids;

use App\Models\KidsProgramme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin KidsProgramme
 */
class KidsProgrammeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'icon' => $this->icon,
            'tags' => $this->tags,
            'sort_order' => $this->sort_order,
        ];
    }
}
