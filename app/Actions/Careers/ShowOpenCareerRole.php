<?php

declare(strict_types=1);

namespace App\Actions\Careers;

use App\Models\CareerRole;

/**
 * Retrieves an open career role by code.
 */
final class ShowOpenCareerRole
{
    public function handle(string $code): CareerRole
    {
        $normalized = strtolower(trim($code));

        return CareerRole::query()
            ->open()
            ->whereRaw('LOWER(code) = ?', [$normalized])
            ->firstOrFail();
    }
}
