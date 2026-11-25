<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\Admin\AdminResource;
use App\Models\RequestNote;
use Illuminate\Http\Request;

/**
 * @mixin RequestNote
 */
class RequestNoteResource extends AdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'author' => $this->author?->name,
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
