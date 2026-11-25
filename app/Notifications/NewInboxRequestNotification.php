<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\InboxRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Queued in-app notice that a new request has arrived in the inbox.
 */
final class NewInboxRequestNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly InboxRequest $request,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, string>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => "New {$this->request->type->value} request",
            'body' => "{$this->request->name}: {$this->request->subject}",
            'request_id' => $this->request->id,
            'request_type' => $this->request->type->value,
            'reference' => $this->request->reference,
        ];
    }
}
