<?php

declare(strict_types=1);

namespace App\Actions\Admin\Learning;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Quizzes\QuizReadiness;
use App\Enums\ItemType;
use App\Models\ClassSession;
use App\Models\LevelModule;
use App\Models\MediaAsset;
use App\Models\ModuleItem;
use App\Models\Programme;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates or updates a content item. Fields that do not belong to the item's type are cleared, and what each type
 * needs is checked against the merged result (so a partial update cannot leave an item half-configured).
 * The type is fixed once created.
 */
final class SaveModuleItem
{
    public function __construct(private readonly AdminAudit $audit) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, Programme $programme, LevelModule $module, array $data): ModuleItem
    {
        $type = ItemType::from((string) $data['type']);

        return DB::transaction(function () use ($actor, $programme, $module, $data, $type): ModuleItem {
            $item = new ModuleItem(['level_module_id' => $module->getKey(), 'type' => $type, 'is_published' => false]);
            $item->sort_order = ((int) ModuleItem::query()->where('level_module_id', $module->getKey())->max('sort_order')) + 1;

            $this->apply($item, $programme, $data);
            $item->save();

            $this->audit->record($actor, 'programme.item_created', $item, ['type' => $type->value, 'module_id' => $module->getKey()], "Added {$type->value} \"{$item->title}\" to {$module->name}");

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, Programme $programme, ModuleItem $item, array $data): ModuleItem
    {
        return DB::transaction(function () use ($actor, $programme, $item, $data): ModuleItem {
            $locked = ModuleItem::query()->whereKey($item->getKey())->lockForUpdate()->firstOrFail();

            $this->apply($locked, $programme, $data);

            if (! $locked->isDirty()) {
                return $locked;
            }

            $fields = array_keys($locked->getDirty());
            $locked->save();

            $this->audit->record($actor, 'programme.item_updated', $locked, ['fields' => $fields], "Updated \"{$locked->title}\"");

            return $locked;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function apply(ModuleItem $item, Programme $programme, array $data): void
    {
        $fill = array_intersect_key($data, array_flip([
            'title', 'duration_minutes', 'is_published', 'media_asset_id', 'external_url', 'instructions', 'due_at', 'max_score', 'class_session_id',
        ]));

        $item->fill($fill);

        // One source only: whichever was sent last wins, and an uploaded file wins over a link sent with it.
        if (($fill['media_asset_id'] ?? null) !== null) {
            $item->external_url = null;
        } elseif (($fill['external_url'] ?? null) !== null) {
            $item->media_asset_id = null;
        }

        $this->clearForeignFields($item);
        $this->check($item, $programme);
    }

    /** A video has no assignment fields, an assignment has no file, and so on. */
    private function clearForeignFields(ModuleItem $item): void
    {
        $keep = match ($item->type) {
            ItemType::Video, ItemType::Document => ['media_asset_id', 'external_url'],
            ItemType::Assignment => ['instructions', 'due_at', 'max_score'],
            ItemType::LiveClass => ['class_session_id'],
            ItemType::Quiz => [],
        };

        foreach (['media_asset_id', 'external_url', 'instructions', 'due_at', 'max_score', 'class_session_id'] as $field) {
            if (! in_array($field, $keep, true)) {
                $item->setAttribute($field, null);
            }
        }
    }

    private function check(ModuleItem $item, Programme $programme): void
    {
        $errors = [];

        switch ($item->type) {
            case ItemType::Video:
            case ItemType::Document:
                if ($item->media_asset_id === null && $item->external_url === null) {
                    $errors['media_asset_id'] = ['Attach an uploaded file or give a link.'];
                } elseif ($item->media_asset_id !== null) {
                    $mime = (string) MediaAsset::query()->whereKey($item->media_asset_id)->value('mime_type');
                    $ok = $item->type === ItemType::Document ? $mime === 'application/pdf' : str_starts_with($mime, 'video/');

                    if (! $ok) {
                        $errors['media_asset_id'] = [$item->type === ItemType::Document ? 'A document must be an uploaded PDF.' : 'A video must be an uploaded video file.'];
                    }
                }
                break;

            case ItemType::Assignment:
                if (blank($item->instructions)) {
                    $errors['instructions'] = ['Add instructions for the assignment.'];
                }

                if ($item->max_score === null) {
                    $errors['max_score'] = ['Set the highest score for the assignment.'];
                }
                break;

            case ItemType::LiveClass:
                $session = $item->class_session_id === null ? null : ClassSession::query()->with('cohort')->find($item->class_session_id);

                if ($session === null || $session->cohort->programme_id !== $programme->getKey()) {
                    $errors['class_session_id'] = ['Choose a class session of a cohort of this programme.'];
                }
                break;

            case ItemType::Quiz:
                // A quiz goes live only when it is complete: settings and at least one question.
                if ($item->is_published) {
                    $problems = QuizReadiness::problems($item);

                    if ($problems !== []) {
                        $errors['is_published'] = $problems;
                    }
                }
                break;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
