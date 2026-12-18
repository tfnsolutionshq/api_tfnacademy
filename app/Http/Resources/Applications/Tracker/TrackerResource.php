<?php

declare(strict_types=1);

namespace App\Http\Resources\Applications\Tracker;

use App\Actions\Applications\Tracker\BuildTracker;
use App\Models\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Application
 */
class TrackerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Application $application */
        $application = $this->resource;

        return app(BuildTracker::class)->handle($application);
    }
}
