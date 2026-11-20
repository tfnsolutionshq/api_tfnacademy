<?php

declare(strict_types=1);

namespace App\Actions\Hub;

use App\Models\HubSpace;

/**
 * Retrieves a single active TFN Hub space by slug with its pricing plans.
 */
final class ShowHubSpace
{
    public function handle(string $slug): HubSpace
    {
        return HubSpace::query()
            ->active()
            ->with(['prices'])
            ->where('slug', strtolower(trim($slug)))
            ->firstOrFail();
    }
}
