<?php

declare(strict_types=1);

namespace App\Actions\Kids;

use App\Enums\LookupGroup;
use App\Models\KidsProgramme;
use App\Models\LookupOption;
use Illuminate\Database\Eloquent\Collection;

/**
 * Retrieves active Kids & Teens programmes and enabled age groups.
 */
final class GetKidsContent
{
    /**
     * @return array{age_groups: list<string>, programmes: Collection<int, KidsProgramme>}
     */
    public function handle(): array
    {
        $ageGroups = LookupOption::query()
            ->forGroup(LookupGroup::KidsAgeGroups)
            ->where('is_enabled', true)
            ->pluck('label')
            ->map(static fn (mixed $label): string => (string) $label)
            ->values()
            ->all();

        $programmes = KidsProgramme::query()
            ->active()
            ->get();

        return [
            'age_groups' => $ageGroups,
            'programmes' => $programmes,
        ];
    }
}
