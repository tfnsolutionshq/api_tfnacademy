<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\ProgrammeCategory;
use App\Support\ProgrammeCache;
use Illuminate\Database\Eloquent\Collection;

/**
 * Returns all programme categories ordered for public display.
 */
final class ListProgrammeCategories
{
    /**
     * @return Collection<int, ProgrammeCategory>
     */
    public function handle(): Collection
    {
        return ProgrammeCache::remember(
            'categories',
            static fn (): Collection => ProgrammeCategory::query()
                ->withCount('publishedProgrammes')
                ->orderBy('sort_order')
                ->get(),
        );
    }
}
