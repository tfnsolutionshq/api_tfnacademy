<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Actions\Student\Shared\OwnRecords;
use App\Enums\EnrolmentStatus;
use App\Models\Enrolment;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * Finds a content item through the learner's own enrolments, never from the id alone. An item is found only in an
 * `active` or `completed` enrolment (with a cohort) of the programme it belongs to; anything else, including another
 * student's cohort, an unpublished item or an unknown id, is the same 404.
 */
final class ResolveLearningItem
{
    public function __construct(
        private readonly OwnRecords $own,
        private readonly LearningCatalogue $catalogue,
    ) {}

    /**
     * @return array{item: ModuleItem, enrolment: Enrolment}
     *
     * @throws ModelNotFoundException<ModuleItem>
     */
    public function handle(User $student, string $itemId, ?string $cohortId = null): array
    {
        $enrolments = $this->own->enrolments($student)
            ->whereIn('status', [EnrolmentStatus::Active->value, EnrolmentStatus::Completed->value])
            ->whereNotNull('cohort_id')
            ->when($cohortId !== null, static fn ($query) => $query->where('cohort_id', $cohortId))
            ->with(['cohort', 'application'])
            ->get()
            // Active first, then the most recently activated.
            ->sortBy([
                static fn (Enrolment $a, Enrolment $b): int => ($a->status === EnrolmentStatus::Active ? 0 : 1) <=> ($b->status === EnrolmentStatus::Active ? 0 : 1),
                static fn (Enrolment $a, Enrolment $b): int => ($b->activated_at?->getTimestamp() ?? 0) <=> ($a->activated_at?->getTimestamp() ?? 0),
                static fn (Enrolment $a, Enrolment $b): int => strcmp($a->id, $b->id),
            ]);

        foreach ($enrolments as $enrolment) {
            $item = $this->catalogue->findItem($enrolment, $itemId);

            if ($item instanceof ModuleItem) {
                return ['item' => $item, 'enrolment' => $enrolment];
            }
        }

        throw (new ModelNotFoundException)->setModel(ModuleItem::class, [$itemId]);
    }
}
