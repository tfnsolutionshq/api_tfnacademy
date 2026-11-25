<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Enums\AuditKind;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Activity-feed entry. Deliberately omits metadata, IP address and user agent (PII).
 *
 * @mixin AuditLog
 */
class ActivityResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $kind = $this->kind !== null
            ? (AuditKind::tryFrom($this->kind) ?? AuditKind::fromAction($this->action))
            : AuditKind::fromAction($this->action);

        return [
            'id' => $this->id,
            'actor' => [
                'id' => $this->actor_id,
                'name' => $this->actor?->name,
                'email' => $this->actor_email,
            ],
            'action' => $this->action,
            'kind' => $kind->value,
            'icon' => $this->icon ?? $kind->icon(),
            'text' => $this->text ?? Str::of($this->action)->replace(['.', '_'], ' ')->ucfirst()->toString(),
            'target' => $this->auditable_id !== null
                ? ['type' => $this->auditable_type, 'id' => $this->auditable_id]
                : null,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
