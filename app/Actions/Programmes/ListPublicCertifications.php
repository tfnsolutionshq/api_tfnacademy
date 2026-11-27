<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\Certification;
use App\Models\Programme;
use App\Support\ProgrammeCache;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists certifications prepared for by at least one published programme. The category and programme filters also
 * narrow the programmes returned with each certification.
 */
final class ListPublicCertifications
{
    /**
     * @return LengthAwarePaginator<int, Certification>
     */
    public function handle(
        ?string $search = null,
        ?string $categorySlug = null,
        ?string $programmeSlug = null,
        int $page = 1,
        int $perPage = 15,
    ): LengthAwarePaginator {
        $search = mb_strtolower(trim((string) $search));
        $categorySlug = strtolower(trim((string) $categorySlug));
        $programmeSlug = strtolower(trim((string) $programmeSlug));

        $cacheKey = sprintf(
            'certifications:q=%s:cat=%s:prog=%s:p=%d:pp=%d',
            md5($search),
            md5($categorySlug),
            md5($programmeSlug),
            $page,
            $perPage,
        );

        return ProgrammeCache::remember(
            $cacheKey,
            function () use ($search, $categorySlug, $programmeSlug, $page, $perPage): LengthAwarePaginator {
                $matching = static function (Builder $query) use ($categorySlug, $programmeSlug): void {
                    /** @var Builder<Programme> $query */
                    $query->published();

                    if ($categorySlug !== '') {
                        $query->whereHas('category', static fn (Builder $category) => $category->where('slug', $categorySlug));
                    }

                    if ($programmeSlug !== '') {
                        $query->where('programmes.slug', $programmeSlug);
                    }
                };

                $query = Certification::query()
                    ->whereHas('programmes', $matching)
                    ->with(['programmes' => static function ($relation) use ($matching): void {
                        $matching($relation->getQuery());
                        $relation->orderBy('programmes.sort_order');
                    }])
                    ->orderBy('name')
                    ->orderBy('id');

                if ($search !== '') {
                    $escaped = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search);
                    $query->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", ["%{$escaped}%"]);
                }

                return $query->paginate(perPage: $perPage, page: $page);
            },
        );
    }
}
