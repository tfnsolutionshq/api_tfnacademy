<?php

declare(strict_types=1);

namespace App\Actions\Admin\Hub;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\HubPlan;
use App\Models\HubPrice;
use App\Models\HubSpace;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a space's rates. The public pricing reads the same rows; existing bookings keep their snapshot.
 */
final class UpdateHubRates
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, string|int|float>  $rates  plan => naira, only the plans being changed
     */
    public function handle(User $actor, HubSpace $space, array $rates): HubSpace
    {
        return DB::transaction(function () use ($actor, $space, $rates): HubSpace {
            $space = HubSpace::query()->whereKey($space->id)->lockForUpdate()->firstOrFail();
            $changes = [];

            foreach ($rates as $plan => $naira) {
                if ($space->price_per_seat && $plan === HubPlan::Hourly->value) {
                    throw ValidationException::withMessages(['hourly' => ["{$space->name} has no hourly plan."]]);
                }

                $kobo = Money::fromNairaString((string) $naira)->kobo();
                $price = HubPrice::query()->firstOrNew(['space_id' => $space->id, 'plan' => $plan]);

                if ($price->exists && $price->price_kobo === $kobo) {
                    continue;
                }

                $changes[$plan] = ['from_kobo' => $price->exists ? $price->price_kobo : null, 'to_kobo' => $kobo];
                $price->fill(['price_kobo' => $kobo, 'currency' => $price->currency ?: 'NGN'])->save();
            }

            if ($changes !== []) {
                $this->audit->record(
                    actor: $actor,
                    action: 'hub.rates_updated',
                    target: $space,
                    metadata: ['changes' => $changes],
                    text: "Updated rates for {$space->name}",
                );
            }

            return $space->load('prices');
        });
    }
}
