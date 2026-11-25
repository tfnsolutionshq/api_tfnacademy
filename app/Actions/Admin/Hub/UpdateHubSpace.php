<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\HubSpace;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Capacity (the guest cap per booking) and the feature list shown publicly. Existing bookings are not changed.
 */
final class UpdateHubSpace
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(User $actor, HubSpace $space, array $values): HubSpace
    {
        return DB::transaction(function () use ($actor, $space, $values): HubSpace {
            $space = HubSpace::query()->whereKey($space->id)->lockForUpdate()->firstOrFail();
            $before = $space->only(array_keys($values));
            $space->fill($values);

            if ($space->isDirty()) {
                $space->save();

                $this->audit->record(
                    actor: $actor,
                    action: 'hub.space_updated',
                    target: $space,
                    metadata: ['before' => $before, 'after' => $values],
                    text: "Updated {$space->name}",
                );
            }

            return $space->load('prices');
        });
    }
}
