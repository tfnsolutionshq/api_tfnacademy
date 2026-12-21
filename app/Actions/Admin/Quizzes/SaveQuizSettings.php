<?php

declare(strict_types=1);

namespace App\Actions\Admin\Quizzes;

use App\Actions\Admin\Audit\AdminAudit;
use App\Models\ModuleItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Time limit, pass mark, attempt limit and whether learners may review answers. Omitted fields are kept. Changes apply
 * to attempts started afterwards: a running attempt keeps the pass mark it started with.
 */
final class SaveQuizSettings
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, ModuleItem $item, array $data): ModuleItem
    {
        ShowQuiz::assertQuiz($item);

        return DB::transaction(function () use ($actor, $item, $data): ModuleItem {
            $locked = ModuleItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();
            $locked->fill(array_intersect_key($data, array_flip(['time_limit_minutes', 'pass_percent', 'max_attempts', 'allow_review'])));

            if (! $locked->isDirty()) {
                return $locked;
            }

            $fields = array_keys($locked->getDirty());
            $locked->save();

            $this->audit->record($actor, 'programme.quiz_settings_updated', $locked, ['fields' => $fields], "Updated the settings of quiz \"{$locked->title}\"");

            return $locked;
        });
    }
}
