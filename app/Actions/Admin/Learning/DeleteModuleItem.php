<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\AssignmentSubmission;
use App\Models\ItemCompletion;
use App\Models\ModuleItem;
use App\Models\QuizAttempt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Deletes an item nobody has worked on. Once a learner has completed it or submitted to it, it can only be unpublished,
 * so progress and submissions are never lost.
 */
final class DeleteModuleItem
{
    public function __construct(private readonly AdminAudit $audit) {}

    public function handle(User $actor, ModuleItem $item): void
    {
        DB::transaction(function () use ($actor, $item): void {
            $locked = ModuleItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if (ItemCompletion::query()->where('module_item_id', $locked->id)->exists()
                || AssignmentSubmission::query()->where('module_item_id', $locked->id)->exists()
                || QuizAttempt::query()->where('module_item_id', $locked->id)->exists()) {
                throw new ConflictHttpException('Learners have already worked on this item, so it cannot be deleted. Unpublish it instead.');
            }

            $title = $locked->title;
            $locked->delete();

            $this->audit->record($actor, 'programme.item_deleted', null, ['item_id' => $locked->id], "Deleted \"{$title}\"");
        });
    }
}
