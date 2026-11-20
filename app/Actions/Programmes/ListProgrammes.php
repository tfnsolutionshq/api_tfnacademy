<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\Programme;
use App\Support\ProgrammeCache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Lists published programmes with optional category filter, case-insensitive search, and pagination.
 */
final class ListProgrammes
{
    /**
     * @return LengthAwarePaginator<int, Programme>
     */
    public function handle(
        ?string $categorySlug = null,
        ?string $search = null,
        int $page = 1,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $normalizedCategory = $categorySlug !== null ? strtolower(trim($categorySlug)) : '';
        $normalizedSearch = $search !== null ? mb_strtolower(trim($search)) : '';

        $cacheKey = sprintf(
            'list:cat=%s:q=%s:p=%d:pp=%d',
            md5($normalizedCategory),
            md5($normalizedSearch),
            $page,
            $perPage,
        );

        return ProgrammeCache::remember(
            $cacheKey,
            function () use ($normalizedCategory, $normalizedSearch, $page, $perPage): LengthAwarePaginator {
                $query = Programme::query()
                    ->published()
                    ->with(['category', 'levels', 'openCohorts'])
                    ->withCount('certifications')
                    ->orderBy('sort_order');

                if ($normalizedCategory !== '') {
                    $query->whereHas('category', function (Builder $categoryQuery) use ($normalizedCategory): void {
                        $categoryQuery->where('slug', $normalizedCategory);
                    });
                }

                if ($normalizedSearch !== '') {
                    $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $normalizedSearch);
                    $pattern = "%{$escaped}%";
                    $tagsExpr = in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)
                        ? 'LOWER(CAST(tags AS CHAR))'
                        : 'LOWER(CAST(tags AS TEXT))';

                    $query->where(function (Builder $q) use ($pattern, $tagsExpr): void {
                        $q->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(short_name) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(tagline) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("{$tagsExpr} LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereRaw("LOWER(tools_text) LIKE ? ESCAPE '!'", [$pattern])
                            ->orWhereHas('certifications', function (Builder $certQuery) use ($pattern): void {
                                $certQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern]);
                            })
                            ->orWhereHas('levels.modules', function (Builder $moduleQuery) use ($pattern): void {
                                $moduleQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                                    ->orWhereRaw("LOWER(description) LIKE ? ESCAPE '!'", [$pattern]);
                            });
                    });
                }

                return $query->paginate(perPage: $perPage, page: $page);
            },
        );
    }
}
