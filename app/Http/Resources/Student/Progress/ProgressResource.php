<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Progress;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The progress, leaderboard and certificate responses are built by their actions as plain arrays, with learner-safe
 * fields only.
 *
 * @property array<string, mixed> $resource
 */
class ProgressResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
