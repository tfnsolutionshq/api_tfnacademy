<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\Cohort;
use App\Models\Programme;
use App\Models\Setting;
use App\Support\Money;
use App\Support\ProgrammeCache;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Programme
 */
class ProgrammeDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Cohort|null $activeCohort */
        $activeCohort = $this->openCohorts->first();

        $seatsAvailable = (int) $this->openCohorts
            ->sum(fn (Cohort $cohort): int => $cohort->seats_available);

        /** @var array{fee_kobo: int, currency: string} $defaults */
        $defaults = ProgrammeCache::remember(
            'settings:default_fee',
            static fn (): array => [
                'fee_kobo' => Setting::courseFeeKobo(),
                'currency' => Setting::currency(),
            ],
        );

        $money = $activeCohort !== null
            ? $activeCohort->effectiveMoney($defaults['fee_kobo'], $this->resource)
            : Money::fromKobo($this->resource->price_override_kobo ?? $defaults['fee_kobo'], $defaults['currency']);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'short_name' => $this->short_name,
            'category' => $this->category?->slug,
            'category_details' => new ProgrammeCategoryResource($this->whenLoaded('category')),
            'icon' => $this->icon,
            'tagline' => $this->tagline,
            'tags' => $this->tags ?? [],
            'tools_text' => $this->tools_text,
            'is_featured' => (bool) $this->is_featured,
            'published_at' => $this->published_at?->toIso8601String(),
            'five_questions' => [
                'need_to_know' => $this->need_to_know,
                'able_to_do' => $this->able_to_do,
                'real_world_problem' => $this->real_world_problem,
                'proof_project' => $this->proof_project,
                'career_translation' => $this->career_translation,
            ],
            'certifications' => CertificationResource::collection($this->whenLoaded('certifications')),
            'levels' => ProgrammeLevelResource::collection($this->whenLoaded('levels')),
            'seats_available' => $seatsAvailable,
            'cohort' => $activeCohort !== null ? new PublicCohortResource($activeCohort) : null,
            'fee_kobo' => $money->kobo(),
            'fee' => $money->format(),
            'currency' => $money->currency(),
        ];
    }
}
