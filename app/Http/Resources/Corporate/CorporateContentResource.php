<?php

declare(strict_types=1);

namespace App\Http\Resources\Corporate;

use App\Models\CorporateTrainingArea;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{
 *   training_areas: Collection<int, CorporateTrainingArea>,
 *   formats: list<array{name: string, description: string}>,
 *   customisation: list<array{name: string, description: string}>,
 *   who_we_train: list<string>,
 *   process_steps: list<array{step: int, title: string, description: string}>,
 *   delivery_options: list<string>
 * } $resource
 */
class CorporateContentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'training_areas' => CorporateTrainingAreaResource::collection($this->resource['training_areas'])->resolve($request),
            'formats' => $this->resource['formats'],
            'customisation' => $this->resource['customisation'],
            'who_we_train' => $this->resource['who_we_train'],
            'process_steps' => $this->resource['process_steps'],
            'delivery_options' => $this->resource['delivery_options'],
        ];
    }
}
