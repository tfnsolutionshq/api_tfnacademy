<?php

declare(strict_types=1);

namespace App\Actions\Programmes;

use App\Models\Programme;
use Illuminate\Support\Collection;

/**
 * Ranks published programmes per rules.md section 15 using config/recommender.php
 * and returns the top 3 matches for an interest area and technical preference (0..2).
 */
final class RecommendProgrammes
{
    /**
     * @return Collection<int, array{programme: Programme, score: float, rank: int}>
     */
    public function handle(string $interest, int $technicalLevel): Collection
    {
        $normalizedInterest = strtolower(trim($interest));

        /** @var array<string, list<string>> $interestMap */
        $interestMap = config('recommender.interest_map', []);
        /** @var array<string, int> $techLevels */
        $techLevels = config('recommender.tech_levels', []);

        $interestList = $interestMap[$normalizedInterest] ?? [];

        $programmes = Programme::query()
            ->published()
            ->with(['category', 'levels', 'openCohorts'])
            ->withCount('certifications')
            ->orderBy('sort_order')
            ->get();

        $scored = $programmes->map(static function (Programme $programme) use ($interestList, $techLevels, $technicalLevel): array {
            $slug = $programme->slug;
            $position = array_search($slug, $interestList, true);

            $interestScore = 0.0;
            if ($position !== false) {
                $bonus = max(0.1, round(0.4 - ((int) $position * 0.1), 1));
                $interestScore = 3.0 + $bonus;
            }

            $programmeTechLevel = (int) ($techLevels[$slug] ?? 1);
            $techScore = (float) (2 - abs($programmeTechLevel - $technicalLevel));

            return [
                'programme' => $programme,
                'score' => round($interestScore + $techScore, 2),
            ];
        });

        return $scored
            ->sort(static function (array $a, array $b): int {
                $scoreCompare = $b['score'] <=> $a['score'];
                if ($scoreCompare !== 0) {
                    return $scoreCompare;
                }

                $featuredCompare = (int) $b['programme']->is_featured <=> (int) $a['programme']->is_featured;
                if ($featuredCompare !== 0) {
                    return $featuredCompare;
                }

                return $a['programme']->sort_order <=> $b['programme']->sort_order;
            })
            ->take(3)
            ->values()
            ->map(static fn (array $item, int $index): array => [
                'programme' => $item['programme'],
                'score' => $item['score'],
                'rank' => $index + 1,
            ]);
    }
}
