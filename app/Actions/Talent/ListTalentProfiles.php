<?php

declare(strict_types=1);

namespace App\Actions\Talent;

use App\Models\TalentProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists published and consented talent profiles with optional programme slug filtering.
 */
final class ListTalentProfiles
{
    /**
     * @return LengthAwarePaginator<int, TalentProfile>
     */
    public function handle(
        ?string $programmeSlug = null,
        int $page = 1,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $query = TalentProfile::query()
            ->publiclyVisible()
            ->with('programme')
            ->orderBy('sort_order')
            ->orderBy('code');

        if ($programmeSlug !== null && $programmeSlug !== '') {
            $normalized = strtolower(trim($programmeSlug));
            $query->whereHas('programme', function (Builder $programmeQuery) use ($normalized): void {
                $programmeQuery->where('slug', $normalized);
            });
        }

        return $query->paginate(perPage: $perPage, page: $page);
    }
}
