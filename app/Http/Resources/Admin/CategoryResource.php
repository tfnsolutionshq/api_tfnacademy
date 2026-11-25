<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\ProgrammeCategory;
use Illuminate\Http\Request;

/**
 * @mixin ProgrammeCategory
 */
class CategoryResource extends AdminResource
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
            'sort_order' => $this->sort_order,
            'programmes_count' => $this->whenCounted('programmes'),
        ];
    }
}
