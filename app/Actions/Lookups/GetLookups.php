<?php

declare(strict_types=1);

namespace App\Actions\Lookups;

use App\Enums\LookupGroup;
use App\Models\LookupOption;

/**
 * Returns all grouped lookup option lists for public forms.
 */
final class GetLookups
{
    /**
     * @return array<string, mixed>
     */
    public function handle(): array
    {
        $grouped = LookupOption::query()
            ->orderBy('group')
            ->orderBy('sort_order')
            ->get()
            ->groupBy(fn (LookupOption $option): string => $option->group->value);

        $result = [];

        foreach (LookupGroup::cases() as $group) {
            $items = $grouped->get($group->value, collect());

            if ($group === LookupGroup::TrainingEnvironments) {
                $result[$group->value] = $items
                    ->map(fn (LookupOption $option): array => [
                        'code' => $option->code,
                        'label' => $option->label,
                        'enabled' => (bool) $option->is_enabled,
                        'note' => $option->metadata['note'] ?? null,
                    ])
                    ->values()
                    ->all();

                continue;
            }

            $result[$group->value] = $items
                ->filter(fn (LookupOption $option): bool => (bool) $option->is_enabled)
                ->map(fn (LookupOption $option): string => $option->label)
                ->values()
                ->all();
        }

        return $result;
    }
}
