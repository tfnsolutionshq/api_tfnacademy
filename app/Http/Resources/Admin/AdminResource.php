<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base class for admin API resources.
 */
abstract class AdminResource extends JsonResource
{
    protected function iso(?CarbonInterface $date): ?string
    {
        return $date?->toIso8601String();
    }

    /**
     * Money fields for the admin frontend: integer `{name}_kobo` plus the naira value as a 2-decimal string `{name}`.
     *
     * @return array<string, int|string>
     */
    protected function money(string $name, int $kobo, string $currency = 'NGN'): array
    {
        return [
            "{$name}_kobo" => $kobo,
            $name => Money::fromKobo($kobo, $currency)->nairaString(),
        ];
    }
}
