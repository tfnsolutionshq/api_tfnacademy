<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\Programme;
use App\Support\ProgrammeCache;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Loads a single published programme with full curriculum, certifications, and open cohort data.
 */
final class ShowProgramme
{
    public function handle(string $slug): Programme
    {
        $programme = ProgrammeCache::remember(
            "detail:{$slug}",
            static fn (): ?Programme => Programme::query()
                ->published()
                ->where('slug', $slug)
                ->with([
                    'category',
                    'certifications',
                    'levels.modules',
                    'levels.projects',
                    'openCohorts',
                ])
                ->first(),
        );

        if ($programme === null) {
            throw (new ModelNotFoundException)->setModel(Programme::class, [$slug]);
        }

        return $programme;
    }
}
