<?php

declare(strict_types=1);

namespace App\Http\Resources\Videos;

use App\Models\VideoCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin VideoCategory
 */
class VideoCategoryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'videos_count' => (int) $this->resource->getAttribute('videos_count'),
        ];
    }
}
