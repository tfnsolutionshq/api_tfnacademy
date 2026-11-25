<?php

declare(strict_types=1);

namespace App\Actions\Audit;

use App\Enums\AuditKind;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Persists an immutable audit log entry.
 *
 * `kind`, `icon` and `text` feed the admin activity feed; when omitted, kind and icon are derived from the action prefix.
 */
final class RecordAuditLog
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        ?User $actor,
        string $action,
        ?Model $auditable = null,
        array $metadata = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
        ?AuditKind $kind = null,
        ?string $text = null,
        ?string $icon = null,
    ): AuditLog {
        $resolvedKind = $kind ?? AuditKind::fromAction($action);

        return AuditLog::query()->create([
            'actor_id' => $actor?->getKey(),
            'actor_email' => $actor?->email,
            'action' => $action,
            'kind' => $resolvedKind->value,
            'icon' => $icon ?? $resolvedKind->icon(),
            'text' => $text !== null ? mb_substr($text, 0, 500) : null,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'metadata' => $metadata,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }
}
