<?php

declare(strict_types=1);

namespace App\Actions\Admin\Content;

use App\Actions\Admin\Audit\AdminAudit;
use App\Actions\Admin\Content\Types\ContentType;
use App\Enums\AuditKind;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Creates (always as a draft) or edits a content record. Edits to published content are live at once.
 */
final class SaveContent
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(User $actor, ContentType $type, array $data, ?Model $existing = null): Model
    {
        return DB::transaction(function () use ($actor, $type, $data, $existing): Model {
            $item = $existing !== null
                ? $type->query()->lockForUpdate()->findOrFail($existing->getKey())
                : $type->query()->getModel()->newInstance();

            $item->fill($type->prepare($data, $existing !== null ? $item : null));
            $changed = array_keys($item->getDirty());
            $item->save();

            $verb = $existing === null ? 'created' : 'updated';

            $this->audit->record(
                actor: $actor,
                action: "{$type->auditKey()}.{$verb}",
                target: $item,
                metadata: ['changed' => $changed],
                text: ucfirst($verb)." {$type->auditKey()} \"{$type->name($item)}\"",
                kind: AuditKind::Cms,
            );

            return $item->refresh()->load($type->relations());
        });
    }
}
