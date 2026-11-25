<?php

declare(strict_types=1);

namespace App\Actions\Admin\Inbox;

use App\Actions\Admin\Audit\AdminAudit;
use App\Enums\AuditKind;
use App\Enums\InboxStatus;
use App\Models\InboxRequest;
use App\Models\RequestNote;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The type-independent work on a request: status, owner and internal notes.
 */
final class ManageInboxRequest
{
    public function __construct(
        private readonly AdminAudit $audit,
    ) {}

    public function changeStatus(User $actor, InboxRequest $request, InboxStatus $status): InboxRequest
    {
        return DB::transaction(function () use ($actor, $request, $status): InboxRequest {
            $locked = InboxRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === $status) {
                return $locked;
            }

            $locked->moveTo($status);
            $this->record($actor, 'request.status_changed', $locked, ['from' => $from->value, 'to' => $status->value], "Marked {$locked->reference} as {$status->value}");

            return $locked;
        });
    }

    public function assign(User $actor, InboxRequest $request, ?string $ownerId): InboxRequest
    {
        return DB::transaction(function () use ($actor, $request, $ownerId): InboxRequest {
            $locked = InboxRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($ownerId !== null && ! $this->candidates($locked)->contains('id', $ownerId)) {
                throw ValidationException::withMessages(['owner_id' => ['Choose an active staff member who can view this request.']]);
            }

            if ($locked->owner_id === $ownerId) {
                return $locked;
            }

            $locked->update(['owner_id' => $ownerId]);

            // Most form tables already have their own assignee column; keep it truthful.
            $source = $locked->source()->first();

            if ($source !== null && in_array('assigned_to', $source->getFillable(), true)) {
                $source->update(['assigned_to' => $ownerId]);
            }

            $this->record($actor, 'request.assigned', $locked, ['owner_id' => $ownerId], $ownerId === null ? "Unassigned {$locked->reference}" : "Assigned {$locked->reference}");

            return $locked;
        });
    }

    /**
     * Active staff who may view this type.
     *
     * @return Collection<int, User>
     */
    public function candidates(InboxRequest $request): Collection
    {
        return User::query()->staff()
            ->where('is_active', true)
            ->with(['roles.permissions', 'permissions'])
            ->orderBy('name')
            ->get()
            ->filter(static fn (User $user): bool => $user->can($request->type->viewPermission()))
            ->values();
    }

    public function addNote(User $actor, InboxRequest $request, string $body): RequestNote
    {
        return DB::transaction(function () use ($actor, $request, $body): RequestNote {
            $note = RequestNote::query()->create([
                'inbox_request_id' => $request->id,
                'author_id' => $actor->id,
                'body' => $body,
            ]);

            // The note text stays out of the activity log.
            $this->record($actor, 'request.note_added', $request, ['note_id' => $note->id], "Added a note to {$request->reference}");

            return $note;
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function record(User $actor, string $action, InboxRequest $request, array $metadata, string $text): void
    {
        $this->audit->record($actor, $action, $request, $metadata, $text, AuditKind::Request);
    }
}
