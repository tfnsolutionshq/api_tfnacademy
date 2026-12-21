<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Enums\ItemType;
use App\Models\Enrolment;
use App\Models\LevelModule;
use App\Models\ModuleItem;
use App\Models\ProgrammeLevel;

/**
 * The learner's course outline: levels, published modules, their items, and what is done or locked.
 */
final class BuildModuleList
{
    public function __construct(
        private readonly LearningCatalogue $catalogue,
        private readonly CompletedItems $completed,
        private readonly CalculateCompletion $completion,
        private readonly UnlockRule $unlock,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(Enrolment $enrolment): array
    {
        $levels = $this->catalogue->levels($enrolment);
        $items = CalculateCompletion::items($levels);
        $done = $this->completed->handle($enrolment, $items);

        return [
            'enrolment' => ['id' => $enrolment->id, 'status' => $enrolment->status->value],
            'cohort' => $enrolment->cohort === null ? null : ['id' => $enrolment->cohort->id, 'name' => $enrolment->cohort->name],
            'server_time' => now()->toIso8601String(),
            'completion' => $this->completion->handle($enrolment, $levels, $done),
            'levels' => $levels->map(fn (ProgrammeLevel $level): array => [
                'id' => $level->id,
                'kind' => $level->kind->value,
                'modules' => $level->modules->map(fn (LevelModule $module): array => $this->module($module, $enrolment, $done))->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * @param  array<string, true>  $done
     * @return array<string, mixed>
     */
    private function module(LevelModule $module, Enrolment $enrolment, array $done): array
    {
        $state = $this->unlock->state($module, $enrolment);
        $finished = $module->items->filter(static fn (ModuleItem $item): bool => isset($done[$item->id]))->count();

        return [
            'id' => $module->id,
            'name' => $module->name,
            'description' => $module->description,
            'is_capstone' => $module->is_capstone,
            'unlock_week' => $module->unlock_week,
            'locked' => $state['locked'],
            'opens_at' => $state['opens_at']?->toIso8601String(),
            'progress' => ['completed' => $finished, 'total' => $module->items->count()],
            'items' => $module->items->map(static fn (ModuleItem $item): array => [
                'id' => $item->id,
                'type' => $item->type->value,
                'title' => $item->title,
                'duration_minutes' => $item->duration_minutes,
                'completed' => isset($done[$item->id]),
                'locked' => $state['locked'],
                'due_at' => $item->type === ItemType::Assignment ? $item->due_at?->toIso8601String() : null,
            ])->values()->all(),
        ];
    }
}
