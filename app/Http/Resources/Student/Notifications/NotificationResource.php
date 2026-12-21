<?php

declare(strict_types=1);

namespace App\Http\Resources\Student\Notifications;

use App\Actions\Student\Notifications\NotificationCategory;
use App\Notifications\AssignmentGradedNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * One of the learner's own notifications, as a fixed set of fields. The stored payload is never returned as it is, so a
 * future notification type cannot leak extra keys.
 *
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $data */
        $data = (array) $this->data;

        return [
            'id' => $this->id,
            'category' => NotificationCategory::for($this->type),
            'title' => $this->text($data['title'] ?? null),
            'body' => $this->text($data['body'] ?? null),
            'link' => $this->link($data),
            'read' => $this->read_at !== null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{kind: string, id: string}|null
     */
    private function link(array $data): ?array
    {
        if ($this->type === AssignmentGradedNotification::class && is_string($data['item_id'] ?? null)) {
            return ['kind' => 'item', 'id' => $data['item_id']];
        }

        $link = $data['link'] ?? null;

        if (is_array($link) && is_string($link['kind'] ?? null) && is_string($link['id'] ?? null)) {
            return ['kind' => $link['kind'], 'id' => $link['id']];
        }

        return null;
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
