<?php

declare(strict_types=1);

namespace App\Http\Resources\Programmes;

use App\Models\Cohort;
use App\Models\Programme;
use App\Models\ProgrammeLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Programme
 */
class ProgrammeCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var list<string> $levelKinds */
        $levelKinds = $this->levels
            ->map(fn (ProgrammeLevel $level): string => $level->kind->value)
            ->values()
            ->all();

        $seatsAvailable = (int) $this->openCohorts
            ->sum(fn (Cohort $cohort): int => $cohort->seats_available);

        $certificationCount = $this->getAttribute('certifications_count') !== null
            ? (int) $this->getAttribute('certifications_count')
            : $this->certifications->count();

        return [
            'slug' => $this->slug,
            'short_name' => $this->short_name,
            'tagline' => $this->tagline,
            'tags' => $this->tags ?? [],
            'category' => $this->category?->slug,
            'icon' => $this->icon,
            'level_kinds' => $levelKinds,
            'certification_count' => $certificationCount,
            'seats_available' => $seatsAvailable,
            'is_featured' => (bool) $this->is_featured,
        ];
    }
}
