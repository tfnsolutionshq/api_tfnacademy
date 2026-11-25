<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\Application;
use App\Models\HubBooking;
use App\Models\InboxRequest;
use Illuminate\Database\Eloquent\Model;

/**
 * Creates the inbox row for a form record, or brings its status in line. Idempotent.
 */
final class SyncInboxRequest
{
    public function __construct(
        private readonly DescribeSubmission $describe,
    ) {}

    /**
     * @return InboxRequest|null the row when it was created by this call
     */
    public function create(Model $source): ?InboxRequest
    {
        // Recorded by staff for an existing student, so nobody wrote in.
        if ($source instanceof Application && $source->consent_version === Application::CONSENT_ADMIN_RECORDED) {
            return null;
        }

        if ($source instanceof HubBooking && $source->created_by !== null) {
            return null;
        }

        if ($this->find($source) !== null) {
            return null;
        }

        $summary = $this->describe->handle($source);
        $sourceStatus = $this->statusOf($source);
        $status = $summary['type']->statusFor($sourceStatus);

        $request = new InboxRequest([
            ...$summary,
            'status' => $status,
            'source_type' => $source->getMorphClass(),
            'source_id' => $source->getKey(),
            // Hub bookings and applications have no owner column; the others may already have one.
            'owner_id' => $source->getAttributes()['assigned_to'] ?? null,
            'resolved_at' => $status->value === 'resolved' ? $source->getAttribute('updated_at') : null,
        ]);

        // A backfilled row keeps the date the person actually wrote in.
        $request->created_at = $source->getAttribute('created_at');
        $request->save();

        return $request;
    }

    public function status(Model $source): void
    {
        $request = $this->find($source);

        $request?->moveTo($request->type->statusFor($this->statusOf($source)));
    }

    public function remove(Model $source): void
    {
        $this->find($source)?->delete();
    }

    private function find(Model $source): ?InboxRequest
    {
        return InboxRequest::withTrashed()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->first();
    }

    private function statusOf(Model $source): string
    {
        $status = $source->getAttribute('status');

        return $status instanceof \BackedEnum ? (string) $status->value : (string) $status;
    }
}
