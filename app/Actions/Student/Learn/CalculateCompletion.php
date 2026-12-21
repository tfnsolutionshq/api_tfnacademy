<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\ProgrammeLevel;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * The one place that works out course completion: finished items divided by published items the learner can see, locked
 * ones included (they are part of the course). `percent` is null when there is nothing to complete yet.
 * The dashboard and the module list both use this, so they can never disagree.
 */
final class CalculateCompletion
{
    public function __construct(
        private readonly LearningCatalogue $catalogue,
        private readonly CompletedItems $completed,
    ) {}

    /**
     * @param  EloquentCollection<int, ProgrammeLevel>|null  $levels  Pass the catalogue already loaded to avoid reloading it.
     * @param  array<string, true>|null  $done  Pass the completed set already worked out.
     * @return array{completed: int, total: int, percent: int|null}
     */
    public function handle(Enrolment $enrolment, ?EloquentCollection $levels = null, ?array $done = null): array
    {
        $levels ??= $this->catalogue->levels($enrolment);
        $items = self::items($levels);
        $done ??= $this->completed->handle($enrolment, $items);

        $total = $items->count();
        $completed = $items->filter(static fn (ModuleItem $item): bool => isset($done[$item->id]))->count();

        return [
            'completed' => $completed,
            'total' => $total,
            'percent' => $total === 0 ? null : (int) round($completed * 100 / $total),
        ];
    }

    /**
     * Every item of the given levels, in course order.
     *
     * @param  EloquentCollection<int, ProgrammeLevel>  $levels
     * @return Collection<int, ModuleItem>
     */
    public static function items(EloquentCollection $levels): Collection
    {
        return $levels->flatMap(static fn (ProgrammeLevel $level) => $level->modules->flatMap(static fn ($module) => $module->items))->values();
    }
}
