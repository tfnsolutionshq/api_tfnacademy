<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\Audit\RecordAuditLog;
use App\Actions\Inbox\SyncInboxRequest;
use App\Enums\AuditKind;
use App\Models\InboxRequest;
use App\Models\Permission;
use App\Models\User;
use App\Notifications\NewInboxRequestNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Feeds the inbox from the public form records without touching the public handlers.
 * Runs inside their transactions, so it uses a savepoint and swallows its own errors:
 * an inbox problem must never fail a visitor's submission or a payment. `inbox:backfill` repairs gaps.
 */
final class InboxSourceObserver
{
    public function __construct(
        private readonly SyncInboxRequest $sync,
        private readonly RecordAuditLog $audit,
    ) {}

    public function created(Model $source): void
    {
        $this->safely(function () use ($source): void {
            $request = $this->sync->create($source);

            if ($request === null) {
                return;
            }

            $this->audit->handle(
                actor: null,
                action: 'request.received',
                auditable: $request,
                metadata: ['type' => $request->type->value, 'reference' => $request->reference],
                kind: AuditKind::Request,
                text: "New {$request->type->value} request from {$request->name}",
            );

            $this->notifyTeam($request);
        });
    }

    public function updated(Model $source): void
    {
        if ($source->wasChanged('status')) {
            $this->safely(fn () => $this->sync->status($source));
        }
    }

    public function deleted(Model $source): void
    {
        $this->safely(fn () => $this->sync->remove($source));
    }

    /**
     * In-app notice to active staff who can view this type (the team emails are sent by the form itself).
     */
    private function notifyTeam(InboxRequest $request): void
    {
        $permission = $request->type->viewPermission();

        if (! Permission::query()->where('name', $permission)->exists()) {
            return;
        }

        $recipients = User::query()
            ->where('is_active', true)
            ->where(static fn (Builder $query) => $query
                ->whereHas('permissions', static fn (Builder $q) => $q->where('name', $permission))
                ->orWhereHas('roles.permissions', static fn (Builder $q) => $q->where('name', $permission)))
            ->get();

        if ($recipients->isNotEmpty()) {
            Notification::send($recipients, (new NewInboxRequestNotification($request))->afterCommit());
        }
    }

    private function safely(callable $work): void
    {
        try {
            DB::transaction(static fn () => $work());
        } catch (Throwable $e) {
            report($e);
        }
    }
}
