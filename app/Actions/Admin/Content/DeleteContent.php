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
 * Soft-deletes a record. The public copy of its media is removed; the private master is kept.
 */
final class DeleteContent
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function handle(User $actor, ContentType $type, Model $item): void
    {
        DB::transaction(function () use ($actor, $type, $item): void {
            $item = $type->query()->lockForUpdate()->findOrFail($item->getKey());
            $name = $type->name($item);

            $type->beforeDelete($item);
            $item->delete();

            $this->audit->record(
                actor: $actor,
                action: "{$type->auditKey()}.deleted",
                target: $item,
                text: "Deleted {$type->auditKey()} \"{$name}\"",
                kind: AuditKind::Cms,
            );
        });
    }
}
