<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\Programme;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds the three demo certificates from docs/specs/certificates.json (OD-05).
 */
class CertificateSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('docs/specs/certificates.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{records: list<array<string, mixed>>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $now = CarbonImmutable::now('UTC');

        // Demo certificate records (OD-05) — replace with real issued certificates in production.
        foreach ($spec['records'] as $recordData) {
            $programmeSlug = (string) $recordData['programme_slug'];
            $programme = Programme::query()->where('slug', $programmeSlug)->first();

            if ($programme === null) {
                throw new RuntimeException("Unknown programme slug [{$programmeSlug}] in certificates.json.");
            }

            $number = strtoupper(trim((string) $recordData['number']));

            Certificate::query()->firstOrCreate(
                ['number' => $number],
                [
                    'holder_name' => (string) $recordData['holder_name'],
                    'programme_id' => $programme->id,
                    'level' => (string) $recordData['level'],
                    'issued_at' => $now,
                    'status' => CertificateStatus::from((string) $recordData['status']),
                    'revoked_at' => null,
                    'revoke_reason' => null,
                ],
            );
        }
    }
}
