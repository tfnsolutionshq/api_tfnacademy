<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Enums\ProgrammeLevelKind;
use App\Enums\StartingPoint;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\ProgrammeLevel;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a learner may see: published modules and items of their own programme, narrowed by where they started.
 * A learner who started at Advanced sees only the Advanced level (when the programme has one); everyone else sees every
 * level in order. Unpublished modules and items never appear.
 */
final class LearningCatalogue
{
    /**
     * Levels with their published modules and items, in order. A fixed number of queries.
     *
     * @return Collection<int, ProgrammeLevel>
     */
    public function levels(Enrolment $enrolment): Collection
    {
        $levels = ProgrammeLevel::query()
            ->where('programme_id', $enrolment->programme_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with([
                'modules' => static fn ($modules) => $modules->where('is_published', true),
                'modules.items' => static fn ($items) => $items->where('is_published', true),
                'modules.items.classSession',
            ])
            ->get();

        if ($this->startsAtAdvanced($enrolment) && $levels->contains(static fn (ProgrammeLevel $level): bool => $level->kind === ProgrammeLevelKind::Advanced)) {
            $levels = $levels->filter(static fn (ProgrammeLevel $level): bool => $level->kind === ProgrammeLevelKind::Advanced)->values();
        }

        return $levels;
    }

    /**
     * One item, only if this enrolment may see it (own programme, published, in a published module, visible level).
     */
    public function findItem(Enrolment $enrolment, string $itemId): ?ModuleItem
    {
        $item = ModuleItem::query()
            ->whereKey($itemId)
            ->where('is_published', true)
            ->whereHas('module', static fn ($module) => $module
                ->where('is_published', true)
                ->whereHas('level', static fn ($level) => $level->where('programme_id', $enrolment->programme_id)))
            ->with(['module.level', 'classSession', 'mediaAsset'])
            ->first();

        if (! $item instanceof ModuleItem) {
            return null;
        }

        $kind = $item->module->level->kind;

        if ($this->startsAtAdvanced($enrolment) && $kind !== ProgrammeLevelKind::Advanced
            && ProgrammeLevel::query()->where('programme_id', $enrolment->programme_id)->where('kind', ProgrammeLevelKind::Advanced->value)->exists()) {
            return null;
        }

        return $item;
    }

    private function startsAtAdvanced(Enrolment $enrolment): bool
    {
        return $enrolment->application?->starting_point === StartingPoint::Advanced;
    }
}
