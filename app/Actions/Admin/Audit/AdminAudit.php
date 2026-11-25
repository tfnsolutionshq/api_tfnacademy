<?php

declare(strict_types=1);

namespace App\Actions\Admin\Audit;

use App\Actions\Audit\RecordAuditLog;
use App\Enums\AuditKind;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The one way admin actions record a state change: wraps {@see RecordAuditLog} (the project's single audit
 * mechanism) and fills IP / user agent from the current request.
 */
final class AdminAudit
{
    public function __construct(
        private readonly RecordAuditLog $recordAuditLog,
    ) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(
        User $actor,
        string $action,
        ?Model $target = null,
        array $metadata = [],
        ?string $text = null,
        ?AuditKind $kind = null,
    ): AuditLog {
        return $this->recordAuditLog->handle(
            actor: $actor,
            action: $action,
            auditable: $target,
            metadata: $metadata,
            ipAddress: request()->ip(),
            userAgent: request()->userAgent(),
            kind: $kind,
            text: $text,
        );
    }
}
