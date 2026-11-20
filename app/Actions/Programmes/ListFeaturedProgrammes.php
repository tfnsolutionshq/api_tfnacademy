<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\Programme;
use App\Support\ProgrammeCache;
use Illuminate\Database\Eloquent\Collection;

/**
 * Returns published featured programmes ordered for public showcase.
 */
final class ListFeaturedProgrammes
{
    /**
     * @return Collection<int, Programme>
     */
    public function handle(): Collection
    {
        return ProgrammeCache::remember(
            'featured',
            static fn (): Collection => Programme::query()
                ->published()
                ->featured()
                ->with(['category', 'levels', 'openCohorts'])
                ->withCount('certifications')
                ->orderBy('sort_order')
                ->get(),
        );
    }
}
