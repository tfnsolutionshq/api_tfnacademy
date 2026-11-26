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
 * Publishes or unpublishes. Repeating a change that is already in place does nothing and records nothing.
 */
final class ChangePublication
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $options
     */
    public function handle(User $actor, ContentType $type, Model $item, bool $publish, array $options = []): Model
    {
        return DB::transaction(function () use ($actor, $type, $item, $publish, $options): Model {
            $item = $type->query()->lockForUpdate()->findOrFail($item->getKey());

            if ($publish) {
                $type->publish($item, $options);
            } else {
                $type->unpublish($item);
            }

            if ($item->isDirty()) {
                $item->save();
                $status = $type->status($item);
                $verb = match (true) {
                    ! $publish => 'unpublished',
                    $status === 'scheduled' => 'scheduled',
                    default => 'published',
                };

                $this->audit->record(
                    actor: $actor,
                    action: "{$type->auditKey()}.{$verb}",
                    target: $item,
                    metadata: ['status' => $status],
                    text: ucfirst($verb)." {$type->auditKey()} \"{$type->name($item)}\"",
                    kind: AuditKind::Cms,
                );
            }

            return $item->refresh()->load($type->relations());
        });
    }
}
