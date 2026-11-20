<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\PromoCodeType;
use App\Models\PromoCode;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Idempotently seeds the three demo promo codes from docs/specs/settings-and-promos.json
 * ONLY when the application environment is not production.
 */
class PromoCodeSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $path = base_path('docs/specs/settings-and-promos.json');
        $raw = file_get_contents($path);

        if ($raw === false) {
            throw new RuntimeException("Unable to read spec file: {$path}");
        }

        /** @var array{promo_codes?: list<array<string, mixed>>} $spec */
        $spec = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);

        foreach ($spec['promo_codes'] ?? [] as $item) {
            $code = PromoCode::normalizeCode((string) $item['code']);

            PromoCode::query()->firstOrCreate(
                ['code' => $code],
                [
                    'type' => PromoCodeType::from((string) $item['type']),
                    'value' => (int) $item['value'],
                    'label' => isset($item['label']) ? (string) $item['label'] : null,
                    'starts_at' => null,
                    'expires_at' => null,
                    'max_redemptions' => null,
                    'redemptions_count' => 0,
                    'is_active' => true,
                ],
            );
        }
    }
}
