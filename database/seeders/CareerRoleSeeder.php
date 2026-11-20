<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CareerRoleStatus;
use App\Models\CareerRole;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds career roles from docs/specs/careers.json (OD-11).
 */
class CareerRoleSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/careers.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{roles: list<array<string, mixed>>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['roles'] as $roleData) {
            CareerRole::query()->firstOrCreate(
                ['code' => strtolower(trim((string) $roleData['code']))],
                [
                    'title' => (string) $roleData['title'],
                    'department' => (string) $roleData['department'],
                    'employment_type' => (string) $roleData['employment_type'],
                    'location' => (string) $roleData['location'],
                    'summary' => (string) $roleData['summary'],
                    'responsibilities' => array_values(array_map('strval', (array) $roleData['responsibilities'])),
                    'requirements' => array_values(array_map('strval', (array) $roleData['requirements'])),
                    'status' => CareerRoleStatus::from((string) $roleData['status']),
                    'sort_order' => (int) $roleData['sort_order'],
                ],
            );
        }
    }
}
