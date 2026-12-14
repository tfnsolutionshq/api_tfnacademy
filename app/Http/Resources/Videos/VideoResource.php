<?php

declare(strict_types=1);

namespace App\Http\Resources\Videos;

use App\Models\Video;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Video
 */
class VideoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'category' => $this->category,
            'icon' => $this->icon,
            'description' => $this->description,
            'video_url' => $this->fileUrl(),
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
