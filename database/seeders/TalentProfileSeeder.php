<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\TalentAvailability;
use App\Models\Programme;
use App\Models\TalentProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds sample graduate profiles from docs/specs/talent.json.
 *
 * IMPORTANT: The profiles in talent.json are fake sample records (OD-05 / OD-07)
 * seeded for development and testing only. They are marked published ONLY with
 * consent_given_at populated and MUST be replaced with real graduate profiles
 * backed by recorded written consent before production deployment.
 */
class TalentProfileSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/talent.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{profiles: list<array<string, mixed>>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $now = CarbonImmutable::now('UTC');

        // Fake sample profiles (OD-05/OD-07) — must be replaced with real consented graduate records.
        foreach ($spec['profiles'] as $index => $profileData) {
            $programmeSlug = (string) $profileData['programme_slug'];
            $programme = Programme::query()->where('slug', $programmeSlug)->first();

            if ($programme === null) {
                throw new RuntimeException("Unknown programme slug [{$programmeSlug}] in talent.json.");
            }

            TalentProfile::query()->firstOrCreate(
                ['code' => strtolower(trim((string) $profileData['code']))],
                [
                    'programme_id' => $programme->id,
                    'name' => (string) $profileData['name'],
                    'role_title' => (string) $profileData['role_title'],
                    'skills' => array_values(array_map('strval', (array) $profileData['skills'])),
                    'availability' => TalentAvailability::from((string) $profileData['availability']),
                    'bio' => (string) $profileData['bio'],
                    'signature_project' => (string) $profileData['signature_project'],
                    'photo_path' => null,
                    'consent_given_at' => $now,
                    'is_published' => true,
                    'sort_order' => $index + 1,
                ],
            );
        }
    }
}
