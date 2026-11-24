<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\Programme;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{programme: Programme, score: float, rank: int} $resource
 */
class RecommendedProgrammeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $card = (new ProgrammeCardResource($this->resource['programme']))->resolve($request);

        return array_merge($card, [
            'rank' => $this->resource['rank'],
            'score' => $this->resource['score'],
        ]);
    }
}
