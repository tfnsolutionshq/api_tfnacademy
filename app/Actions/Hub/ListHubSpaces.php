<?php

declare(strict_types=1);

namespace App\Actions\Hub;

use App\Models\HubSpace;
use Illuminate\Database\Eloquent\Collection;

/**
 * Lists all active TFN Hub spaces with their pricing plans.
 */
final class ListHubSpaces
{
    /**
     * @return Collection<int, HubSpace>
     */
    public function handle(): Collection
    {
        return HubSpace::query()
            ->active()
            ->with(['prices'])
            ->orderBy('sort_order')
            ->get();
    }
}
