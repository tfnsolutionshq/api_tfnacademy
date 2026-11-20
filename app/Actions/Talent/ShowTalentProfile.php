<?php

declare(strict_types=1);

namespace App\Actions\Talent;

use App\Models\TalentProfile;

/**
 * Retrieves a single published and consented talent profile by code.
 */
final class ShowTalentProfile
{
    public function handle(string $code): TalentProfile
    {
        $normalized = strtolower(trim($code));

        return TalentProfile::query()
            ->publiclyVisible()
            ->with('programme')
            ->whereRaw('LOWER(code) = ?', [$normalized])
            ->firstOrFail();
    }
}
