<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Finance;

use App\Models\PaymentEvent;
use Illuminate\Http\Request;

/**
 * A payment with its history, including failed attempts and anything a person should check.
 */
class PaymentDetailResource extends PaymentResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $events = $this->events->sortBy([['created_at', 'asc'], ['id', 'asc']])->values();

        return [
            ...parent::toArray($request),
            'events' => $events->map(fn (PaymentEvent $event): array => [
                'event' => $event->event->value,
                'from_status' => $event->from_status,
                'to_status' => $event->to_status,
                'needs_review' => $event->metadata['needs_review'] ?? null,
                'reason' => $event->metadata['reason'] ?? $event->metadata['event_type'] ?? $event->metadata['gateway_status'] ?? null,
                'actor' => $event->actor?->name,
                'created_at' => $this->iso($event->created_at),
            ])->all(),
        ];
    }
}
