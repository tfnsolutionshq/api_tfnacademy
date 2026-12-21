<?php

declare(strict_types=1);

namespace App\Actions\Student\Learn;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\EnrolmentStatus;
use App\Exceptions\ItemLockedException;
use App\Models\Enrolment;
use App\Models\ItemCompletion;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Ticks off a video or document. Idempotent: a repeat changes nothing and records nothing. Assignments, quizzes and
 * live classes complete through their own flows and are refused here.
 */
final class MarkItemComplete
{
    public function __construct(
        private readonly UnlockRule $unlock,
        private readonly RecordAuditLog $audit,
    ) {}

    /**
     * @return array{completion: ItemCompletion, created: bool}
     *
     * @throws ItemLockedException
     */
    public function handle(User $student, Enrolment $enrolment, ModuleItem $item, ?string $ip = null, ?string $userAgent = null): array
    {
        if ($enrolment->status !== EnrolmentStatus::Active) {
            throw new AccessDeniedHttpException('This course is read-only because your enrolment is no longer active.');
        }

        if (! $item->type->selfCompletable()) {
            throw new ConflictHttpException('This item is completed through its own activity, not by marking it done.');
        }

        $state = $this->unlock->state($item->module, $enrolment);

        if ($state['locked']) {
            throw new ItemLockedException($state['opens_at']);
        }

        // No locking read of a row that may not exist yet: under MySQL that takes a gap lock and two simultaneous requests
        // deadlock. The unique key (one completion per enrolment and item) is what keeps this safe; the loser of a race
        // gets the duplicate-key error and returns the winner's row. A real deadlock is retried.
        return DB::transaction(function () use ($student, $enrolment, $item, $ip, $userAgent): array {
            $existing = $this->find($enrolment, $item);

            if ($existing instanceof ItemCompletion) {
                return ['completion' => $existing, 'created' => false];
            }

            try {
                $completion = ItemCompletion::query()->create([
                    'enrolment_id' => $enrolment->id,
                    'module_item_id' => $item->id,
                    'completed_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                // A locking read sees the winner's committed row; a plain read would use this transaction's older snapshot.
                $completion = $this->find($enrolment, $item, lock: true);

                if (! $completion instanceof ItemCompletion) {
                    throw new ConflictHttpException('This could not be saved. Please try again.');
                }

                return ['completion' => $completion, 'created' => false];
            }

            $this->audit->handle($student, 'learn.item_completed', $completion, ['item_id' => $item->id, 'type' => $item->type->value], $ip, $userAgent);

            return ['completion' => $completion, 'created' => true];
        }, 3);
    }

    private function find(Enrolment $enrolment, ModuleItem $item, bool $lock = false): ?ItemCompletion
    {
        $query = ItemCompletion::query()
            ->where('enrolment_id', $enrolment->id)
            ->where('module_item_id', $item->id);

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }
}
