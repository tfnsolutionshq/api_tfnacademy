<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Quizzes\QuizReadiness;
use App\Enums\ItemType;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SetItemPublished
{
    public function __construct(private readonly AdminAudit $audit) {}

    public function handle(User $actor, ModuleItem $item, bool $published): ModuleItem
    {
        return DB::transaction(function () use ($actor, $item, $published): ModuleItem {
            $locked = ModuleItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->is_published === $published) {
                return $locked;
            }

            if ($published && $locked->type === ItemType::Quiz) {
                $problems = QuizReadiness::problems($locked);

                if ($problems !== []) {
                    throw ValidationException::withMessages(['is_published' => $problems]);
                }
            }

            $locked->update(['is_published' => $published]);

            $this->audit->record($actor, $published ? 'programme.item_published' : 'programme.item_unpublished', $locked, [], ($published ? 'Published' : 'Unpublished')." \"{$locked->title}\"");

            return $locked;
        });
    }
}
