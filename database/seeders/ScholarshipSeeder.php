<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Scholarship;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently (create-if-missing) seeds the 7 scholarships from docs/specs/scholarships.json.
 */
class ScholarshipSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/scholarships.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{scholarships: list<array<string, mixed>>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['scholarships'] as $item) {
            Scholarship::query()->firstOrCreate(
                ['code' => (string) $item['code']],
                [
                    'name' => (string) $item['name'],
                    'percent' => (int) $item['percent'],
                    'icon' => isset($item['icon']) ? (string) $item['icon'] : null,
                    'badge' => isset($item['badge']) ? (string) $item['badge'] : null,
                    'description' => (string) $item['description'],
                    'requirements' => array_values(array_map('strval', (array) $item['requirements'])),
                    'applicant_prompt' => (string) $item['applicant_prompt'],
                    'requires_financial_circumstances' => (bool) ($item['requires_financial_circumstances'] ?? false),
                    'eligibility_rule' => isset($item['eligibility_rule']) && is_array($item['eligibility_rule'])
                        ? $item['eligibility_rule']
                        : null,
                    'sort_order' => (int) ($item['sort_order'] ?? 0),
                    'is_draft_addition' => (bool) ($item['is_draft_addition'] ?? false),
                    'is_active' => true,
                ],
            );
        }
    }
}
