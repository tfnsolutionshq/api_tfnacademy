<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\ProgrammeCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProgrammeCategory
 */
class ProgrammeCategoryResource extends JsonResource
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
            'icon' => $this->icon,
            'sort_order' => $this->sort_order,
            'programmes_count' => $this->whenCounted('publishedProgrammes'),
        ];
    }
}
