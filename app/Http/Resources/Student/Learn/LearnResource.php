<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Learn;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The learning responses are built by the Learn actions as plain arrays, with learner-safe fields only.
 *
 * @property array<string, mixed> $resource
 */
class LearnResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
