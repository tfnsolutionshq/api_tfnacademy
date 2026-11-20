<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LookupGroup;
use App\Models\LookupOption;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Idempotently seeds lookup option lists from docs/specs/lookups.json and
 * docs/specs/kids-and-corporate.json.
 */
class LookupOptionSeeder extends Seeder
{
    public function run(): void
    {
        $lookupsPath = base_path('docs/specs/lookups.json');
        $lookupsRaw = file_get_contents($lookupsPath);

        if ($lookupsRaw === false) {
            throw new RuntimeException("Unable to read spec file: {$lookupsPath}");
        }

        $kidsPath = base_path('docs/specs/kids-and-corporate.json');
        $kidsRaw = file_get_contents($kidsPath);

        if ($kidsRaw === false) {
            throw new RuntimeException("Unable to read spec file: {$kidsPath}");
        }

        $hubPath = base_path('docs/specs/hub.json');
        $hubRaw = file_get_contents($hubPath);

        if ($hubRaw === false) {
            throw new RuntimeException("Unable to read spec file: {$hubPath}");
        }

        /** @var array<string, mixed> $lookups */
        $lookups = json_decode($lookupsRaw, true, 512, JSON_THROW_ON_ERROR);
        /** @var array{kids: array{age_groups: list<string>}} $kidsSpec */
        $kidsSpec = json_decode($kidsRaw, true, 512, JSON_THROW_ON_ERROR);
        /** @var array{budget_ranges: list<string>} $hubSpec */
        $hubSpec = json_decode($hubRaw, true, 512, JSON_THROW_ON_ERROR);

        $simpleGroups = [
            LookupGroup::States->value => (array) $lookups['states'],
            LookupGroup::Genders->value => (array) $lookups['genders'],
            LookupGroup::EducationLevels->value => (array) $lookups['education_levels'],
            LookupGroup::CurrentStatuses->value => (array) $lookups['current_statuses'],
            LookupGroup::HeardAboutOptions->value => (array) $lookups['heard_about_options'],
            LookupGroup::StartingPoints->value => (array) $lookups['starting_points'],
            LookupGroup::ContactTopics->value => (array) $lookups['contact_topics'],
            LookupGroup::EngagementTypes->value => (array) $lookups['engagement_types'],
            LookupGroup::KidsAgeGroups->value => $kidsSpec['kids']['age_groups'],
            LookupGroup::BudgetRanges->value => $hubSpec['budget_ranges'],
        ];

        foreach ($simpleGroups as $group => $items) {
            foreach (array_values($items) as $index => $label) {
                $labelString = (string) $label;

                LookupOption::query()->firstOrCreate(
                    [
                        'group' => $group,
                        'code' => Str::slug($labelString, '_'),
                    ],
                    [
                        'label' => $labelString,
                        'is_enabled' => true,
                        'metadata' => null,
                        'sort_order' => $index + 1,
                    ],
                );
            }
        }

        $environmentLabels = [
            'inperson' => 'In-person (Awka)',
            'remote' => 'Remote / Online',
        ];

        foreach (array_values((array) $lookups['training_environments']) as $index => $envData) {
            /** @var array{code: string, enabled: bool, note?: string} $envData */
            $code = (string) $envData['code'];

            LookupOption::query()->firstOrCreate(
                [
                    'group' => LookupGroup::TrainingEnvironments->value,
                    'code' => $code,
                ],
                [
                    'label' => $environmentLabels[$code] ?? ucfirst($code),
                    'is_enabled' => (bool) $envData['enabled'],
                    'metadata' => isset($envData['note']) ? ['note' => (string) $envData['note']] : null,
                    'sort_order' => $index + 1,
                ],
            );
        }
    }
}
