<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\Programme;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Certificate>
 */
class CertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => 'TFN-CERT-'.fake()->unique()->numerify('####'),
            'holder_name' => fake()->firstName().' '.fake()->lastName(),
            'programme_id' => Programme::factory(),
            'level' => 'Beginner',
            'issued_at' => CarbonImmutable::now('UTC')->subDays(7),
            'status' => CertificateStatus::Valid,
            'revoked_at' => null,
            'revoke_reason' => null,
        ];
    }

    public function revoked(string $reason = 'Issued in error'): static
    {
        return $this->state(fn (): array => [
            'status' => CertificateStatus::Revoked,
            'revoked_at' => CarbonImmutable::now('UTC'),
            'revoke_reason' => $reason,
        ]);
    }
}
