<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Quizzes;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Quiz authoring responses are built by the quiz actions as plain arrays (staff see correct answers).
 *
 * @property array<string, mixed> $resource
 */
class QuizResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
